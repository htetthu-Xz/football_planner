<?php

namespace App\Http\Controllers;

use App\Services\MatchResults;
use App\Services\PublicAnnouncements;
use App\Services\ResultProgression;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PublicHomeController extends Controller
{
    public function __construct(private MatchResults $results, private ResultProgression $progression, private PublicAnnouncements $announcements) {}

    public function index(): Response
    {
        return Inertia::render('PublicHome', ['matchCenter' => $this->payload()]);
    }

    public function feed(): JsonResponse
    {
        return response()->json($this->payload())->header('Cache-Control', 'no-store');
    }

    /**
     * Public, read-only projection. Never send internal reports, roster members or recipients.
     *
     * @return array<string,mixed>
     */
    private function payload(): array
    {
        $season = DB::table('seasons')->where('status', '<>', 'archived')->orderByDesc('starts_on')->first();
        $history = DB::table('seasons')->where('status', 'archived')->orderByDesc('ends_on')->first();
        $published = DB::table('competitions')->whereNotNull('current_rule_version_id')
            ->whereIn('status', ['rules_published', 'drawn', 'live', 'completed', 'archived']);
        $active = $season ? (clone $published)->where('season_id', $season->id)->whereNull('archived_at')
            ->whereIn('status', ['rules_published', 'drawn', 'live'])->orderByDesc('id')->get() : collect();
        $latest = (clone $published)->where(function ($q) {
            $q->where('status', 'completed')->orWhereNotNull('archived_at');
        })->orderByDesc('id')->first();
        $competitions = $active->isNotEmpty() ? $active : collect($latest ? [$latest] : []);
        $matches = collect();
        foreach ($competitions as $c) {
            $fixtures = DB::table('fixtures')->where('competition_id', $c->id)
                ->where('rule_version_id', $c->current_rule_version_id)->whereNotNull('published_at')
                ->whereNull('superseded_at')->orderBy('kickoff_at')->get();
            $views = $this->results->views($c, $fixtures);
            foreach ($views as $v) {
                $official = $v['status'] === 'finalized' ? $v['official'] : null;
                $score = in_array($v['status'], ['live', 'awaiting_result'], true) && $v['live_home'] !== null && $v['live_away'] !== null
                    ? [(int) $v['live_home'], (int) $v['live_away']] : $official;
                $matches->push([
                    'id' => $v['id'], 'competition_id' => (int) $c->id, 'competition' => $c->name,
                    'home' => $v['home'], 'away' => $v['away'], 'phase' => $v['phase'],
                    'kickoff' => $v['kickoff'], 'kickoff_iso' => $v['kickoff_iso'], 'venue' => $v['venue'],
                    'status' => $v['status'], 'score' => $score,
                ]);
            }
        }
        $live = $matches->where('status', 'live')->sortBy('kickoff_iso')->values();
        $waiting = $matches->where('status', 'awaiting_result')->sortByDesc('kickoff_iso')->values();
        $upcoming = $matches->where('status', 'scheduled')->sortBy('kickoff_iso')->values();
        $finished = $matches->where('status', 'finalized')->sortByDesc('kickoff_iso')->values();
        $feature = $live->first() ?? $waiting->first() ?? $upcoming->first() ?? $finished->first();
        $selected = $competitions->first(fn ($c) => (int) $c->id === ($feature['competition_id'] ?? 0)) ?? $competitions->first();
        $projection = $selected && $selected->status !== 'rules_published' ? $this->progression->calculate((int) $selected->id) : null;
        $tables = array_map(fn ($table) => [
            'key' => $table['key'], 'rows' => array_map(fn ($row) => array_intersect_key($row, array_flip(['name', 'rank', 'p', 'gd', 'pts'])), $table['rows']),
        ], $projection['tables'] ?? []);
        $state = $live->isNotEmpty() ? 'live' : ($waiting->isNotEmpty() ? 'pending' : ($upcoming->isNotEmpty() ? 'upcoming' :
            ($active->isNotEmpty() ? 'waiting' : ($latest ? 'off' : 'empty'))));
        if ($active->isEmpty() && $latest && $latest->status === 'completed' && ! $latest->archived_at && $season && (int) $latest->season_id === (int) $season->id) {
            $state = 'completed';
        }
        $news = $this->announcements->home();

        return [
            'state' => $state, 'season' => $season?->name, 'history' => $history?->name,
            'competition' => $selected ? ['id' => (int) $selected->id, 'name' => $selected->name] : null,
            'featured' => $feature, 'fixtures' => $live->concat($waiting)->concat($upcoming)->concat($finished)->values()->all(),
            'tables' => $tables, 'champion' => ($projection['complete'] ?? false) ? $projection['champion'] : null,
            'news' => $news, 'updated' => now()->timezone('Asia/Yangon')->format('H:i:s'), 'server_now' => now()->toIso8601String(),
        ];
    }
}
