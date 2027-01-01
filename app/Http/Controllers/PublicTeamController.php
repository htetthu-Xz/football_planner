<?php

namespace App\Http\Controllers;

use App\Services\CompetitionRecords;
use App\Services\PublicLineups;
use App\Services\PublicMatchProjection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class PublicTeamController extends Controller
{
    /** @var array<int,array<string,mixed>> */
    private array $statistics = [];

    public function __construct(private CompetitionRecords $records, private PublicMatchProjection $matches, private PublicLineups $lineups) {}

    private function publishedTeams(): Builder
    {
        return DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')
            ->join('seasons as s', 's.id', '=', 'st.season_id')->join('competitions as c', 'c.id', '=', 'sq.competition_id')
            ->join('roster_versions as v', 'v.id', '=', 'sq.published_roster_version_id')
            ->whereColumn('v.squad_id', 'sq.id')->whereColumn('c.season_id', 'st.season_id')->whereNotNull('v.published_at')->where('v.status', 'approved')
            ->where('sq.context', 'internal')
            ->select('sq.id as squad_id', 'st.id as season_team_id', 'st.display_name_snapshot as name', 'st.class_label', 's.name as season', 's.id as season_id', 'c.id as competition_id', 'c.name as competition', 'v.id as roster_id', 'c.status as competition_status')
            ->orderByRaw("CASE WHEN c.status = 'live' THEN 0 WHEN c.status IN ('drawn','rules_published','registration') THEN 1 ELSE 2 END")->orderByDesc('c.id');
    }

    public function index(): Response
    {
        $this->statistics = [];
        $season = DB::table('seasons')->where('status', '<>', 'archived')->orderByDesc('starts_on')->first();
        if (! $season) {
            $latest = $this->publishedTeams()->reorder()->orderByDesc('s.starts_on')->first();
            $season = $latest ? DB::table('seasons')->where('id', $latest->season_id)->first() : null;
        }
        $rows = $season ? $this->publishedTeams()->where('st.season_id', $season->id)->get()->unique('season_team_id')->sortBy('name')->values() : collect();
        $ids = $rows->pluck('roster_id');
        $counts = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->whereIn('m.roster_version_id', $ids)
            ->where('m.public_publishable', true)->where('p.publication_allowed', true)->groupBy('m.roster_version_id')
            ->selectRaw('m.roster_version_id, COUNT(*) as total')->pluck('total', 'roster_version_id');
        $teams = $rows->map(fn ($row) => $this->summary($row, (int) ($counts[$row->roster_id] ?? 0)))->all();
        $competitionNames = $rows->pluck('competition')->unique()->values();

        return Inertia::render('PublicTeamHub', ['mode' => 'teams', 'payload' => ['teams' => $teams, 'season' => $season?->name, 'current' => $season?->status !== 'archived', 'competition' => $competitionNames->count() === 1 ? $competitionNames->first() : null]]);
    }

    public function show(int $team): Response
    {
        $this->statistics = [];
        $row = $this->publishedTeams()->where('st.id', $team)->first();
        abort_unless($row !== null, 404);
        $members = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')
            ->where('m.roster_version_id', $row->roster_id)->where('m.public_publishable', true)->where('p.publication_allowed', true)->orderBy('m.jersey_number')
            ->get(['m.player_id', 'm.display_name_snapshot as name', 'm.jersey_number as jersey', 'm.position']);
        $allPlayers = $this->stats((int) $row->competition_id)['players'] ?? [];
        $stats = is_array($allPlayers) ? array_column(array_filter($allPlayers, fn ($p) => is_array($p) && ($p['team_id'] ?? null) === (int) $row->squad_id), null, 'player_id') : [];
        $players = $members->map(function ($m) use ($stats) {
            $p = $stats[$m->player_id] ?? null;

            return ['name' => $m->name, 'jersey' => (int) $m->jersey, 'position' => $m->position, 'apps' => (int) ($p['apps'] ?? 0), 'goals' => (int) ($p['goals'] ?? 0)];
        })->all();
        $c = DB::table('competitions')->where('id', $row->competition_id)->first();
        $matches = $c ? array_values(array_filter($this->matches->fixtures($c), fn ($m) => in_array((int) $row->squad_id, [$m['home_id'], $m['away_id']], true))) : [];

        return Inertia::render('PublicTeamHub', ['mode' => 'team', 'payload' => ['team' => $this->summary($row, count($players)), 'players' => $players, 'matches' => $matches, 'server_now' => now()->toIso8601String()]]);
    }

    /** @return array<string,mixed> */
    private function stats(int $competition): array
    {
        if (! isset($this->statistics[$competition])) {
            $c = DB::table('competitions')->where('id', $competition)->first();
            $this->statistics[$competition] = $c && $this->matches->source($c) ? $this->records->read($c) : ['teams' => [], 'players' => []];
        }

        return $this->statistics[$competition];
    }

    /** @return array<string,mixed> */
    private function summary(stdClass $row, int $count): array
    {
        $allTeams = $this->stats((int) $row->competition_id)['teams'] ?? [];
        $t = is_array($allTeams) ? (array_column($allTeams, null, 'id')[(int) $row->squad_id] ?? null) : null;

        return ['id' => (int) $row->season_team_id, 'name' => $row->name, 'class_label' => $row->class_label, 'competition' => $row->competition, 'competition_id' => (int) $row->competition_id,
            'season' => $row->season, 'players' => $count, 'p' => (int) ($t['p'] ?? 0), 'w' => (int) ($t['w'] ?? 0), 'd' => (int) ($t['d'] ?? 0), 'l' => (int) ($t['l'] ?? 0), 'gf' => (int) ($t['gf'] ?? 0)];
    }

    public function match(int $fixture): Response
    {
        return Inertia::render('PublicTeamHub', ['mode' => 'match', 'payload' => $this->matchPayload($fixture)]);
    }

    public function matchFeed(int $fixture): JsonResponse
    {
        return response()->json($this->matchPayload($fixture))->header('Cache-Control', 'no-store');
    }

    /** @return array<string,mixed> */
    private function matchPayload(int $id): array
    {
        $match = $this->matches->match($id);
        $f = DB::table('fixtures')->where('id', $id)->firstOrFail();

        return ['match' => $match, 'lineups' => $this->lineups->publicView($f), 'server_now' => now()->toIso8601String()];
    }
}
