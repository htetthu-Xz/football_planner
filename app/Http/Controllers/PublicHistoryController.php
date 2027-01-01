<?php

namespace App\Http\Controllers;

use App\Services\AwardRecords;
use App\Services\CompetitionRecords;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class PublicHistoryController extends Controller
{
    public function __construct(private CompetitionRecords $records) {}

    private function completed(): Builder
    {
        return DB::table('competitions')->whereIn('status', ['completed', 'archived'])->whereNotNull('current_rule_version_id');
    }

    /** @return list<array<string,mixed>> */
    private function entries(int $season): array
    {
        return array_values($this->completed()->where('season_id', $season)->orderByDesc('id')->get()->map(function ($c) {
            $entry = $this->entry($c);

            return $entry ? [...$entry, 'award_count' => count($this->awards((int) $c->season_id, (int) $c->id))] : null;
        })->filter()->all());
    }

    public function index(Request $request): Response
    {
        $seasons = DB::table('seasons')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name', 'status']);
        $selected = $request->query('season');
        if ($selected !== null) {
            abort_unless(is_string($selected) && ctype_digit($selected), 404);
            $season = $seasons->firstWhere('id', (int) $selected);
            abort_unless($season !== null, 404);
            $entries = $this->entries((int) $season->id);
        } else {
            $completed = $this->completed()->pluck('season_id')->all();
            $candidates = $seasons->filter(fn ($s) => in_array($s->id, $completed, true))->sortBy(fn ($s) => $s->status === 'archived' ? 1 : 0);
            $season = $seasons->first();
            $entries = [];
            foreach ($candidates as $candidate) {
                $records = $this->entries((int) $candidate->id);
                if ($records !== []) {
                    $season = $candidate;
                    $entries = $records;
                    break;
                }
            }
        }

        return Inertia::render('PublicHistory', ['mode' => 'index', 'seasons' => $seasons->map(fn ($s) => $this->season($s))->all(),
            'season' => $season ? $this->season($season) : null, 'competitions' => $entries, 'record' => null,
            'awards' => $season ? $this->awards((int) $season->id, null) : []]);
    }

    public function detail(int $competition): Response
    {
        $c = $this->completed()->where('id', $competition)->first();
        abort_unless($c !== null, 404);
        $season = DB::table('seasons')->where('id', $c->season_id)->first();
        $record = $this->entry($c);
        abort_unless($season !== null && $record !== null, 404);

        return Inertia::render('PublicHistory', ['mode' => 'detail', 'seasons' => [], 'season' => $this->season($season),
            'competitions' => [], 'record' => $record, 'awards' => $this->awards((int) $season->id, $competition)]);
    }

    /** @return array{id:int,name:string,archived:bool} */
    private function season(stdClass $s): array
    {
        return ['id' => (int) $s->id, 'name' => $s->name, 'archived' => $s->status === 'archived'];
    }

    /** @return array<string,mixed>|null */
    private function entry(stdClass $c): ?array
    {
        $r = $this->records->read($c);
        if (! $r['complete'] || $r['integrity_warning'] || ! $r['champion']) {
            return null;
        }
        $placements = [];
        foreach ($r['teams'] as $team) {
            $rank = $team['rank'];
            // Rank four is only a placement in a real third-place playoff, never an arbitrary league consolation.
            if (in_array($rank, [1, 2, 3], true) || ($rank === 4 && $r['format'] !== 'league')) {
                $placements[] = ['rank' => $rank, 'name' => $team['name']];
            }
        }
        $f = $r['final'];

        return ['id' => (int) $c->id, 'name' => $c->name, 'format' => $r['format'], 'champion' => $r['champion'],
            'teams' => count($r['teams']), 'matches' => (int) $r['finalized_count'], 'placements' => $placements,
            'final' => $f ? ['home' => $f['home'], 'away' => $f['away'], 'score' => $f['score'], 'penalties' => $f['penalties']] : null];
    }

    /**
     * Only public-approved names and explicitly published awards, never internal notes or identifiers.
     *
     * @return list<array<string,mixed>>
     */
    private function awards(int $season, ?int $competition): array
    {
        return array_values(DB::table('season_awards as a')
            ->join('player_profiles as p', 'p.id', '=', 'a.player_id')
            ->join('roster_members as m', 'm.id', '=', 'a.roster_member_id')
            ->join('roster_versions as v', 'v.id', '=', 'm.roster_version_id')
            ->join('squads as s', 's.id', '=', 'v.squad_id')
            ->join('season_teams as st', 'st.id', '=', 's.season_team_id')
            ->where('a.season_id', $season)->where('p.season_id', $season)->where('st.season_id', $season)
            ->whereColumn('s.season_team_id', 'a.season_team_id')->whereColumn('m.player_id', 'a.player_id')
            ->where('s.context', 'internal')->where('v.status', 'approved')
            ->where('a.status', 'published')->whereNotNull('a.published_at')->whereIn('a.category', AwardRecords::CATEGORIES)
            ->where('p.publication_allowed', true)->where('m.public_publishable', true)
            ->when($competition !== null, fn ($q) => $q->where('a.competition_id', $competition)->where('s.competition_id', $competition)
                ->whereNotNull('v.published_at')->whereColumn('v.id', 's.published_roster_version_id'),
                fn ($q) => $q->whereNull('a.competition_id')->whereNull('s.competition_id')->whereExists(function ($sub) {
                    $sub->selectRaw('1')->from('squads as ps')
                        ->join('competitions as pc', 'pc.id', '=', 'ps.competition_id')
                        ->join('roster_versions as pv', 'pv.id', '=', 'ps.published_roster_version_id')
                        ->join('roster_members as pm', 'pm.roster_version_id', '=', 'pv.id')
                        ->whereColumn('pc.season_id', 'a.season_id')->whereColumn('ps.season_team_id', 'a.season_team_id')
                        ->whereColumn('pv.squad_id', 'ps.id')->whereColumn('pm.player_id', 'a.player_id')
                        ->where('ps.context', 'internal')->where('pv.status', 'approved')->whereNotNull('pv.published_at')
                        ->where('pm.public_publishable', true)->whereIn('pc.status', ['completed', 'archived']);
                }))
            ->orderByRaw("CASE a.category WHEN 'best_forward' THEN 0 WHEN 'best_midfielder' THEN 1 WHEN 'best_defender' THEN 2 WHEN 'best_goalkeeper' THEN 3 ELSE 4 END")
            ->orderBy('a.player_name')->get(['a.category', 'a.custom_title', 'a.player_name', 'a.team_name', 'a.jersey'])
            ->map(fn ($a) => ['category' => $a->category, 'custom_title' => $a->custom_title, 'player' => $a->player_name, 'team' => $a->team_name, 'jersey' => (int) $a->jersey])->all());
    }
}
