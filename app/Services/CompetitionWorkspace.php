<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

class CompetitionWorkspace
{
    public function __construct(private FootballRoster $roster, private CompetitionDraw $draw, private MatchSchedule $matches) {}

    /** @return array<string,mixed> */
    public function context(int $id, string $tab): array
    {
        $c = $this->roster->row('competitions', $id);
        $season = $this->roster->row('seasons', (int) $c->season_id);
        $entries = DB::table('squads')->where('competition_id', $id)->count();
        $eligible = count($this->draw->entrants($id));
        $approved = DB::table('squads as sq')->join('roster_versions as v', 'v.id', '=', 'sq.current_roster_version_id')->where('sq.competition_id', $id)->whereColumn('v.squad_id', 'sq.id')->where('v.status', 'approved')->count();
        $source = $this->matches->source($c);
        $fixtures = DB::table('fixtures')->where('competition_id', $id)->whereNull('superseded_at');
        $count = (clone $fixtures)->count();
        $published = (clone $fixtures)->whereNotNull('published_at')->count();
        $rows = (clone $fixtures)->whereNull('published_at')->whereNotNull('kickoff_at')->whereNotNull('venue')->get();
        $ready = $rows->filter(fn ($f) => $this->matches->mutableForView($f, $c, $season) && Carbon::parse($f->kickoff_at, 'UTC')->isFuture())->count();
        $open = $season->status === 'registration' && in_array($c->status, ['draft', 'registration'], true) && now()->lt(Carbon::parse($c->registration_deadline, 'UTC'));
        $archived = $season->status === 'archived' || $c->archived_at || $c->status === 'archived';
        $hasRules = (bool) $c->current_rule_version_id;
        $hasSource = $source !== null;
        $awaitingDraw = $c->status === 'rules_published';
        $next = $awaitingDraw ? 'rules' : ($hasSource ? 'fixtures' : ($hasRules || ($entries >= 2 && $eligible === $entries) ? 'rules' : 'teams'));
        $action = $next === 'teams' ? 'register_teams' : ($next === 'rules' ? ($awaitingDraw ? 'continue_draw' : 'configure_rules') : 'schedule');
        $current = (clone $fixtures)->orderBy('kickoff_at')->orderBy('source_index')->get();
        $finalized = $current->where('status', 'finalized')->count();
        $publishedResolved = $current->filter(fn ($f) => $f->published_at && $f->home_squad_id && $f->away_squad_id && $f->home_squad_id !== $f->away_squad_id);
        $submitted = DB::table('match_lineups as l')->join('fixtures as f', 'f.id', '=', 'l.fixture_id')->where('f.competition_id', $id)->whereNull('f.superseded_at')->whereNotNull('f.published_at')->whereNotNull('f.home_squad_id')->whereNotNull('f.away_squad_id')->where('l.status', 'submitted')->where(fn ($q) => $q->whereColumn('l.squad_id', 'f.home_squad_id')->orWhereColumn('l.squad_id', 'f.away_squad_id'))->count();
        $chosen = null;
        if ($archived || $c->status === 'completed') {
            $next = 'overview'; $action = 'workflow_read_only';
        } elseif ($hasSource && ! $awaitingDraw && $count > 0) {
            $results = app(MatchResults::class);
            $chosen = $publishedResolved->first(fn ($f) => $f->status === 'live' && $results->ready($f))
                ?? $publishedResolved->first(fn ($f) => $f->status === 'awaiting_result' && $results->ready($f))
                ?? $publishedResolved->first(fn ($f) => $f->status === 'scheduled' && $results->ready($f));
            if ($chosen && $results->writable($c)) {
                $next = 'results'; $action = match ($chosen->status) {'live' => 'workflow_live', 'awaiting_result' => 'workflow_report', default => 'workflow_start'};
            } else {
                $chosen = null;
                $needs = $current->first(fn ($f) => ! $f->published_at && $this->matches->mutableForView($f, $c, $season));
                if ($needs) {
                    $next = 'fixtures'; $action = 'schedule';
                } else {
                    $chosen = $publishedResolved->first(fn ($f) => $f->status === 'scheduled' && $f->kickoff_at && Carbon::parse($f->kickoff_at, 'UTC')->isFuture());
                    $next = 'results';
                    $action = $chosen ? 'workflow_waiting' : ($finalized === $count ? 'workflow_standings' : 'workflow_progression');
                }
            }
        }

        return ['id' => $id, 'name' => $c->name, 'season_name' => $season->name, 'status' => $c->status, 'archived' => (bool) $archived, 'registration_open' => $open, 'tab' => $tab,
            'rules_available' => $hasRules || $eligible >= 2, 'fixtures_available' => $hasSource, 'has_rules' => $hasRules, 'has_source' => $hasSource, 'awaiting_draw' => $awaitingDraw, 'next' => $next,
            'registered' => $entries, 'approved' => $approved, 'fixtures' => $count, 'published' => $published, 'ready' => $ready, 'needs_schedule' => max(0, $count - $published - $ready),
            'next_action' => $action, 'next_fixture_id' => $chosen?->id, 'next_kickoff' => $chosen?->kickoff_at ? Carbon::parse($chosen->kickoff_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d\TH:i') : null, 'next_lineups' => $chosen ? DB::table('match_lineups')->where('fixture_id', $chosen->id)->where('status', 'submitted')->whereIn('squad_id', [$chosen->home_squad_id, $chosen->away_squad_id])->count() : null, 'lineups_submitted' => $submitted, 'lineup_slots' => $publishedResolved->count() * 2, 'finalized' => $finalized,
            'duration' => $source['rules']['duration'] ?? null, 'deadline_local' => Carbon::parse($c->registration_deadline, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d\TH:i')];
    }

    /** @return list<stdClass> */
    public function entries(int $id): array
    {
        $rows = DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->where('sq.competition_id', $id)->select('sq.id', 'st.id as season_team_id', 'st.display_name_snapshot', 'st.class_label', 'sq.current_roster_version_id')->orderBy('st.display_name_snapshot')->orderBy('sq.id')->get();
        foreach ($rows as $row) {
            $row->latest = $this->roster->latest((int) $row->id);
            $row->member_count = $row->latest ? DB::table('roster_members')->where('roster_version_id', $row->latest->id)->count() : 0;
            $row->issued_count = $row->latest ? DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('m.roster_version_id', $row->latest->id)->whereNotNull('p.user_id')->count() : 0;
            $row->accounts_ready = $row->latest?->status === 'approved' && $row->member_count > 0 && $row->issued_count === $row->member_count;
        }

        return array_values($rows->all());
    }

    /** @return array<string,string|int> */
    public function listQuery(\Illuminate\Http\Request $r): array
    {
        $query = [];
        foreach (['search', 'phase', 'status'] as $key) {
            $value = $r->query($key);
            if (is_string($value) && $value !== '') $query[$key] = mb_substr($value, 0, 200);
        }
        if ($r->integer('page', 1) > 1) $query['page'] = min(10000, $r->integer('page'));
        return $query;
    }

    public function contextualUrl(string $path, \Illuminate\Http\Request $r): string
    {
        $query = $this->listQuery($r);
        return $path.($query ? '?'.http_build_query($query) : '');
    }

    public function assertSquad(int $competition, int $squad): void
    {
        abort_unless(DB::table('squads')->where('id', $squad)->where('competition_id', $competition)->where('context', 'internal')->exists(), 404);
    }

    public function assertFixture(int $competition, int $fixture): void
    {
        abort_unless(DB::table('fixtures')->where('id', $fixture)->where('competition_id', $competition)->exists(), 404);
    }
}
