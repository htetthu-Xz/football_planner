<?php

namespace App\Http\Controllers;

use App\Services\MatchSchedule;
use App\Services\PublicMatchProjection;
use App\Services\ResultProgression;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class PublicCompetitionController extends Controller
{
    public function __construct(private PublicMatchProjection $publicMatches, private MatchSchedule $schedule, private ResultProgression $progression) {}

    private function published(): Builder
    {
        return DB::table('competitions as c')->join('seasons as s', 's.id', '=', 'c.season_id')
            ->whereNotNull('c.current_rule_version_id')
            ->whereIn('c.status', ['rules_published', 'drawn', 'live', 'completed', 'archived'])
            ->select('c.*', 's.name as season_name', 's.status as season_status', 's.starts_on as season_start')
            ->orderByDesc('s.starts_on')->orderByDesc('c.id');
    }

    /** @return Collection<int, stdClass> */
    private function currentRows(): Collection
    {
        $season = DB::table('seasons')->where('status', '<>', 'archived')->orderByDesc('starts_on')->value('id');

        return $season ? $this->published()->where('c.season_id', $season)->get() : collect();
    }

    private function active(stdClass $c): bool
    {
        return ! $c->archived_at && $c->season_status !== 'archived' && in_array($c->status, ['rules_published', 'drawn', 'live'], true);
    }

    public function index(Request $request): Response
    {
        $rows = $this->currentRows();
        $active = $rows->filter(fn ($c) => $this->active($c))->values();
        // A live competition takes precedence if an exceptional overlap exists.
        $current = $active->firstWhere('status', 'live') ?? $active->first();
        $history = $this->published()->where(fn ($q) => $q->whereIn('c.status', ['completed', 'archived'])->orWhereNotNull('c.archived_at'))->paginate(10);

        return Inertia::render('PublicCompetitionHub', ['mode' => 'competitions', 'payload' => [
            'current' => $current ? $this->summary($current) : null,
            'other' => $active->filter(fn ($c) => $c->id !== $current?->id)->map(fn ($c) => $this->summary($c))->values()->all(),
            'completed' => $history->getCollection()->map(fn ($c) => $this->summary($c, includeFeatured: false))->all(),
            'previous' => $history->previousPageUrl(), 'next' => $history->nextPageUrl(),
            'server_now' => now()->toIso8601String(),
        ]]);
    }

    public function detail(int $competition): Response
    {
        return Inertia::render('PublicCompetitionHub', ['mode' => 'detail', 'payload' => $this->detailPayload($this->competition($competition))]);
    }

    public function detailFeed(int $competition): JsonResponse
    {
        return response()->json($this->detailPayload($this->competition($competition)))->header('Cache-Control', 'no-store');
    }

    public function matches(Request $request): Response
    {
        return Inertia::render('PublicCompetitionHub', ['mode' => 'matches', 'payload' => $this->matchesPayload($request)]);
    }

    public function matchesFeed(Request $request): JsonResponse
    {
        return response()->json($this->matchesPayload($request))->header('Cache-Control', 'no-store');
    }

    private function competition(int $id): stdClass
    {
        $c = $this->published()->where('c.id', $id)->first();
        abort_unless($c !== null, 404);

        return $c;
    }

    /** @return array<string,mixed> */
    private function matchesPayload(Request $request): array
    {
        $rows = $this->currentRows();
        if ($rows->isEmpty()) {
            $latest = $this->published()->whereIn('c.status', ['completed', 'archived'])->first();
            $rows = collect($latest ? [$latest] : []);
        }
        $options = $rows->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->values()->all();
        $requested = $request->query('competition');
        if ($requested !== null && $requested !== 'all') {
            abort_unless(is_string($requested) && ctype_digit($requested), 404);
            $requested = (int) $requested;
            $chosen = $rows->firstWhere('id', $requested);
            if (! $chosen) {
                $chosen = $this->competition($requested);
                $options[] = ['id' => (int) $chosen->id, 'name' => $chosen->name];
            }
        } else {
            $chosen = $requested === 'all' ? null : ($rows->first(fn ($c) => $this->active($c) && $c->status === 'live') ?? $rows->first(fn ($c) => $this->active($c)) ?? $rows->first());
        }
        $selected = $chosen ? collect([$chosen]) : $rows;
        $matches = $selected->flatMap(fn ($c) => $this->fixtures($c))->values()->all();

        return ['options' => $options, 'selected' => $chosen ? (int) $chosen->id : 'all', 'matches' => $matches, 'server_now' => now()->toIso8601String()];
    }

    private function rule(stdClass $c): stdClass
    {
        return DB::table('competition_rule_versions')->where('competition_id', $c->id)->where('id', $c->current_rule_version_id)->firstOrFail();
    }

    /** @return array<string,mixed>|null */
    private function source(stdClass $c): ?array
    {
        $source = $this->schedule->source($c);

        return $source && (int) $source['rule_id'] === (int) $c->current_rule_version_id ? $source : null;
    }

    // Only official published schedules can expose time, venue or score.
    /** @return list<array<string,mixed>> */
    private function fixtures(stdClass $c): array
    {
        return $this->publicMatches->fixtures($c);
    }

    /**
     * @param  list<array<string,mixed>>|null  $knownMatches
     * @param  array<string,mixed>|null  $knownProgress
     * @return array<string,mixed>
     */
    private function summary(stdClass $c, ?array $knownMatches = null, ?array $knownProgress = null, bool $includeFeatured = true): array
    {
        $rule = $this->rule($c);
        $rules = json_decode($rule->rules, true);
        $names = json_decode($rule->entrants, true);
        $fixtures = collect($includeFeatured ? ($knownMatches ?? $this->fixtures($c)) : []);
        $featured = $fixtures->firstWhere('status', 'live') ?? $fixtures->firstWhere('status', 'awaiting_result') ??
            $fixtures->where('status', 'scheduled')->sortBy('kickoff_iso')->first() ?? $fixtures->where('status', 'finalized')->sortByDesc('kickoff_iso')->first();
        $p = $knownProgress ?? ($this->source($c) && in_array($c->status, ['completed', 'archived'], true) ? $this->progression->calculate((int) $c->id) : null);

        return ['id' => (int) $c->id, 'name' => $c->name, 'season' => $c->season_name, 'status' => $c->status,
            'format' => $rules['format'], 'teams' => count($names), 'featured' => $featured, 'champion' => ($p['complete'] ?? false) ? $p['champion'] : null];
    }

    /** @return array<string,mixed> */
    private function detailPayload(stdClass $c): array
    {
        $rule = $this->rule($c);
        $rules = json_decode($rule->rules, true);
        $entrants = array_column(json_decode($rule->entrants, true), 'name', 'id');
        $source = $this->source($c);
        $fixtures = $this->fixtures($c);
        $progress = $source ? $this->progression->calculate((int) $c->id) : null;
        $tables = array_map(fn ($t) => ['key' => $t['key'], 'rows' => array_map(fn ($r) => array_intersect_key($r, array_flip(['name', 'rank', 'p', 'w', 'd', 'l', 'gf', 'ga', 'gd', 'pts'])), $t['rows'])], $progress['tables'] ?? []);
        $groups = [];
        if ($source && $source['draw_id'] && $rules['format'] === 'group') {
            $draw = DB::table('competition_draw_versions')->where('id', $source['draw_id'])->first();
            foreach (json_decode($draw->allocation, true)['groups'] as $i => $members) {
                $groups[] = ['key' => 'group:'.$i, 'teams' => array_map(fn ($id) => $entrants[$id], $members)];
            }
        }
        $summary = $this->summary($c, $fixtures, $progress);
        $summary['champion'] = ($progress['complete'] ?? false) ? $progress['champion'] : null;

        return ['competition' => $summary, 'matches' => $fixtures, 'tables' => $tables, 'groups' => $groups, 'entrants' => array_values($entrants),
            'draw_ready' => (bool) $source, 'rules' => array_intersect_key($rules, array_flip(['duration', 'players_per_side', 'substitutes_limit', 'rounds', 'points', 'tiebreak', 'final_resolution', 'knockout_tie', 'third_place'])),
            'bracket' => $source ? $this->bracket($source, $fixtures, $progress, $entrants) : ['nodes' => [], 'root' => null],
            'server_now' => now()->toIso8601String()];
    }

    /**
     * @param  array<string,mixed>  $source
     * @param  list<array<string,mixed>>  $fixtures
     * @param  array<string,mixed>|null  $progress
     * @param  array<int,string>  $entrants
     * @return array<string,mixed>
     */
    private function bracket(array $source, array $fixtures, ?array $progress, array $entrants): array
    {
        $specs = $source['fixtures'];
        $published = array_column($fixtures, null, 'index');
        $projected = array_column($progress['matches'] ?? [], null, 'number');
        $placement = [];
        foreach ($specs as $i => $s) {
            if ($s['kind'] === 'placement') {
                $placement[(int) $s['index']] = $i;
            }
        }
        $nodes = [];
        $used = [];
        $candidate = [];
        foreach ($specs as $i => $s) {
            if (! in_array($s['kind'], ['knockout', 'placement', 'third_place'], true)) {
                continue;
            }
            $v = $published[$i] ?? null;
            $p = $projected[$i + 1] ?? null;
            $side = function ($ref, string $key) use ($v, $entrants, $placement, $p) {
                $team = is_int($ref) ? $ref : (is_array($ref) ? ($ref['team'] ?? null) : null);
                $from = null;
                $outcome = null;
                if (is_array($ref) && (isset($ref['winner']) || isset($ref['loser']))) {
                    $outcome = isset($ref['winner']) ? 'winner' : 'loser';
                    $from = (int) $ref[$outcome];
                } elseif (is_string($ref)) {
                    $parts = explode(':', $ref);
                    if (in_array($parts[0], ['w', 'l'], true)) {
                        $outcome = $parts[0] === 'w' ? 'winner' : 'loser';
                        $from = $placement[(int) $parts[1]] ?? null;
                    }
                    if ($parts[0] === 'g') {
                        return ['name' => $p[$key] ?? $v[$key] ?? null, 'group' => (int) $parts[1], 'rank' => (int) $parts[2], 'from' => null, 'outcome' => null];
                    }
                }

                return ['name' => $p[$key] ?? ($team ? ($entrants[$team] ?? null) : null), 'from' => $from, 'outcome' => $outcome, 'group' => null, 'rank' => null];
            };
            $home = $side($s['home'], 'home');
            $away = $side($s['away'], 'away');
            $third = $s['kind'] === 'third_place' || ($s['kind'] === 'placement' && preg_match('/^(?:third|3rd)[ -]place(?: match)?$/i', trim((string) $s['name']))) ||
                ($s['kind'] === 'placement' && trim((string) $s['name']) === trans('stage9.third_prize', [], 'my'));
            $eligible = $s['kind'] === 'knockout' || ($s['kind'] === 'placement' && (
                $home['rank'] === 1 || $away['rank'] === 1 ||
                ($home['outcome'] === 'winner' && ($candidate[$home['from']] ?? false)) ||
                ($away['outcome'] === 'winner' && ($candidate[$away['from']] ?? false))));
            $candidate[$i] = $eligible && ! $third;
            foreach ([$home, $away] as $side) {
                if ($candidate[$i] && $side['outcome'] === 'winner' && $side['from'] !== null) {
                    $used[$side['from']] = true;
                }
            }
            $nodes[] = ['index' => $i, 'kind' => $s['kind'], 'round' => $s['round'] ?? null, 'name' => $s['name'] ?? null, 'third' => (bool) $third,
                'home' => $home, 'away' => $away, 'status' => $v['status'] ?? 'unannounced', 'score' => $v['score'] ?? null, 'penalties' => $v['penalties'] ?? null,
                'winner' => ($v['status'] ?? null) === 'finalized' ? ($p['winner'] ?? null) : null,
                'kickoff' => $v['kickoff'] ?? null, 'kickoff_iso' => $v['kickoff_iso'] ?? null];
        }
        $roots = array_keys(array_filter($candidate, fn ($eligible, $i) => $eligible && ! isset($used[$i]), ARRAY_FILTER_USE_BOTH));

        return ['nodes' => $nodes, 'root' => count($roots) === 1 ? $roots[0] : null];
    }
}
