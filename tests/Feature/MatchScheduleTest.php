<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CompetitionDraw;
use App\Services\MatchSchedule;
use App\Services\NoticeCenter;
use App\Services\ResultProgression;
use App\Services\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MatchScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $committee;

    private User $captain;

    private User $coach;

    private User $player;

    private User $outsider;

    private int $season;

    private int $competition;

    private array $squads = [];

    private array $members = [];

    private function sign(User $u): void
    {
        $this->actingAs($u)->withSession(['auth_version' => $u->auth_version]);
    }

    private function setupCompetition(string $format = 'group', int $count = 5, int $rounds = 1): void
    {
        $this->committee = User::factory()->create(['role' => 'committee']);
        $this->season = DB::table('seasons')->insertGetId(['name' => 'Academic year', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString(), 'status' => 'registration']);
        $this->competition = DB::table('competitions')->insertGetId(['season_id' => $this->season, 'name' => 'Futsal', 'status' => 'registration', 'registration_deadline' => now()->addDay(), 'min_roster' => 5, 'max_roster' => 8, 'players_per_side' => 5, 'substitutes_limit' => 3]);
        $this->coach = User::factory()->create(['role' => 'coach', 'season_id' => $this->season]);
        $this->outsider = User::factory()->create(['role' => 'coach', 'season_id' => $this->season]);
        for ($i = 1; $i <= $count; $i++) {
            $t = DB::table('teams')->insertGetId(['name' => 'Class '.$i, 'type' => 'internal']);
            $st = DB::table('season_teams')->insertGetId(['season_id' => $this->season, 'team_id' => $t, 'display_name_snapshot' => 'Class '.$i, 'class_label' => 'Year '.$i, 'status' => 'active']);
            $sq = DB::table('squads')->insertGetId(['season_team_id' => $st, 'competition_id' => $this->competition, 'scope_key' => 'internal:'.$this->competition.':'.$st, 'context' => 'internal', 'status' => 'registered']);
            $v = DB::table('roster_versions')->insertGetId(['squad_id' => $sq, 'version_no' => 1, 'status' => 'approved', 'decided_by' => $this->committee->id, 'decided_at' => now()]);
            DB::table('squads')->where('id', $sq)->update(['current_roster_version_id' => $v, 'published_roster_version_id' => $v]);
            $this->squads[] = $sq;
            for ($j = 1; $j <= 8; $j++) {
                $u = User::factory()->create(['role' => 'player', 'season_id' => $this->season]);
                $p = DB::table('player_profiles')->insertGetId(['user_id' => $u->id, 'season_id' => $this->season, 'full_name' => "Player $i-$j", 'public_display_name' => "Player $i-$j", 'class_label' => 'Year '.$i]);
                $m = DB::table('roster_members')->insertGetId(['roster_version_id' => $v, 'player_id' => $p, 'display_name_snapshot' => "Player $i-$j", 'class_label_snapshot' => 'Year '.$i, 'jersey_number' => $j, 'position' => 'forward']);
                $this->members[$sq][] = $m;
                if ($i === 1 && $j === 1) {
                    $this->captain = $u;
                    DB::table('team_assignments')->insert(['season_team_id' => $st, 'user_id' => $u->id, 'kind' => 'captain', 'granted_by' => $this->committee->id, 'starts_at' => now()]);
                    DB::table('team_assignments')->insert(['season_team_id' => $st, 'user_id' => $this->coach->id, 'kind' => 'coach', 'granted_by' => $this->committee->id, 'starts_at' => now()]);
                }
                if ($i === 1 && $j === 2) {
                    $this->player = $u;
                }
            }
        }
        $this->sign($this->committee);
        $p = ['format' => $format, 'entrant_ids' => array_column(app(CompetitionDraw::class)->entrants($this->competition), 'id'), 'groups' => ($count === 4 ? [2, 2] : [3, 2]), 'rounds' => $rounds, 'duration' => 40, 'matches' => [['name' => 'Final', 'home' => 'g:0:1', 'away' => 'g:1:1'], ['name' => 'Third place', 'home' => 'g:0:2', 'away' => 'g:1:2']], 'points' => ['win' => 3, 'draw' => 1, 'loss' => 0], 'tiebreak' => ['gd', 'gs'], 'final_resolution' => 'playoff', 'knockout_tie' => 'penalties', 'third_place' => false];
        $base = '/committee/competitions/'.$this->competition.'/builder';
        $this->post($base.'/publish', $p)->assertSessionHasNoErrors();
        if ($format !== 'league') {
            $this->post($base.'/draw', ['rule_id' => DB::table('competitions')->value('current_rule_version_id')])->assertSessionHasNoErrors();
        }
    }

    private function ready(): array
    {
        return DB::table('fixtures')->where('competition_id', $this->competition)->whereNull('superseded_at')->whereNull('published_at')->whereNotNull('kickoff_at')->get(['id', 'revision'])->map(fn ($f) => ['id' => $f->id, 'revision' => $f->revision])->all();
    }

    private function date(int $days = 1): string
    {
        return now()->addDays($days)->timezone('Asia/Yangon')->format('Y-m-d\TH:i');
    }

    private function ownFixture(): object
    {
        return DB::table('fixtures')->where(fn ($q) => $q->where('home_squad_id', $this->squads[0])->orWhere('away_squad_id', $this->squads[0]))->whereNotNull('home_squad_id')->whereNotNull('away_squad_id')->first();
    }

    private function base($fixture): string
    {
        return '/committee/fixtures/'.$fixture->id;
    }

    private function publishFixture(): object
    {
        $f = $this->ownFixture();
        $this->put($this->base($f), ['kickoff' => $this->date(), 'venue' => 'University ground', 'revision' => 0])->assertSessionHasNoErrors();
        $this->post('/committee/competitions/'.$this->competition.'/fixtures/publish', ['expected' => $this->ready()])->assertSessionHasNoErrors();

        return DB::table('fixtures')->where('id', $f->id)->first();
    }

    public function test_schedule_materialization_publish_and_reschedule(): void
    {
        $this->setupCompetition();
        $this->assertDatabaseCount('fixtures', 6);
        app(MatchSchedule::class)->materialize($this->competition);
        $this->assertDatabaseCount('fixtures', 6);
        $f = $this->ownFixture();
        $pending = DB::table('fixtures')->whereNull('home_squad_id')->first();
        $this->put($this->base($f), ['kickoff' => $this->date(-1), 'venue' => 'University ground', 'revision' => 0])->assertSessionHasErrors('kickoff');
        $this->put($this->base($f), ['kickoff' => $this->date(), 'venue' => 'University ground', 'revision' => 0])->assertSessionHasNoErrors();
        $this->put($this->base($pending), ['kickoff' => $this->date(), 'venue' => 'University ground', 'revision' => 0])->assertSessionHasErrors('kickoff');
        $this->put($this->base($pending), ['kickoff' => $this->date(3), 'venue' => 'University ground', 'revision' => 0])->assertSessionHasNoErrors();
        $this->sign($this->captain);
        $this->get('/my/matches/'.$f->id)->assertNotFound();
        $this->sign($this->committee);
        $this->post('/committee/competitions/'.$this->competition.'/fixtures/publish', ['expected' => $this->ready()])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fixture_schedule_versions', 2);
        $this->assertEquals(2, DB::table('fixtures')->whereNotNull('published_at')->count());
        $this->assertGreaterThan(0, DB::table('notifications')->where('recipient_id', $this->coach->id)->where('source_type', 'fixture')->count());
        $this->post('/committee/competitions/'.$this->competition.'/fixtures/publish', ['expected' => $this->ready()])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fixture_schedule_versions', 2);
        $this->put($this->base($f), ['kickoff' => $this->date(2), 'venue' => 'Main ground', 'revision' => 2])->assertSessionHasErrors('reason');
        $this->put($this->base($f), ['kickoff' => $this->date(2), 'venue' => 'Main ground', 'revision' => 2, 'reason' => 'Ground maintenance'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fixture_schedule_versions', 3);
        $this->put($this->base($f), ['kickoff' => $this->date(2), 'venue' => 'Old ground', 'revision' => 2, 'reason' => 'Stale'])->assertSessionHasErrors('general');
        $this->sign($this->coach);
        $this->get('/my/matches/'.$f->id)->assertInertia(fn (Assert $p) => $p->component('workspace/FixtureDetail')->where('fixture.venue', 'Main ground')->has('history', 2)->where('lineups.0.editable', true));
        $this->get('/my/matches/'.$pending->id)->assertForbidden();
        $notice = DB::table('notifications')->where('recipient_id', $this->coach->id)->where('source_id', $f->id)->first();
        $this->post('/my/match-notices/'.$notice->id.'/read')->assertRedirect('/my/matches/'.$f->id);
        $this->assertNotNull(DB::table('notifications')->where('id', $notice->id)->value('read_at'));
    }

    public function test_direct_lineup_permissions_revision_and_locks(): void
    {
        $this->setupCompetition('league', 2);
        $f = $this->publishFixture();
        $sq = $this->squads[0];
        $url = "/my/matches/$f->id/lineups/$sq";
        $selection = array_map(fn ($id) => ['member_id' => $id, 'selection' => 'starting'], array_slice($this->members[$sq], 0, 5));
        $this->sign($this->player);
        $this->put($url, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection])->assertForbidden();
        $this->sign($this->outsider);
        $this->get('/my/matches/'.$f->id)->assertForbidden();
        $this->put($url, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection])->assertForbidden();
        $this->sign($this->captain);
        $this->put($url, ['revision' => 0, 'submit_lineup' => true, 'selection' => array_slice($selection, 0, 4)])->assertSessionHasErrors('selection');
        $this->put($url, ['revision' => 0, 'submit_lineup' => false, 'selection' => array_slice($selection, 0, 4)])->assertSessionHasNoErrors();
        $this->sign($this->player);
        $this->get('/my/matches/'.$f->id)->assertInertia(fn (Assert $p) => $p->where('lineups.0.status', 'not_submitted')->has('lineups.0.members', 0));
        $this->sign($this->coach);
        $this->put($url, ['revision' => 1, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('match_lineups', ['fixture_id' => $f->id, 'squad_id' => $sq, 'status' => 'submitted', 'revision' => 2]);
        $this->sign($this->committee);
        $this->get($this->base($f))->assertInertia(fn (Assert $p) => $p->where('lineups.0.status', 'submitted')->where('lineups.0.editable', false)->has('lineups.0.members', 5));
        $this->put($url, ['revision' => 2, 'submit_lineup' => true, 'selection' => $selection])->assertForbidden();
        $this->sign($this->captain);
        $this->put($url, ['revision' => 1, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasErrors('general');
        $this->put($url, ['revision' => 2, 'submit_lineup' => false, 'selection' => array_slice($selection, 0, 4)])->assertSessionHasErrors('general');
        $selection[4] = ['member_id' => $this->members[$sq][5], 'selection' => 'starting'];
        $this->put($url, ['revision' => 2, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('match_lineup_versions', 2);
        $wrong = $selection;
        $wrong[0]['member_id'] = $this->members[$this->squads[1]][0];
        $this->put($url, ['revision' => 3, 'submit_lineup' => true, 'selection' => $wrong])->assertSessionHasErrors('selection');
        DB::table('fixtures')->where('id', $f->id)->update(['started_at' => now(), 'status' => 'live']);
        $this->put($url, ['revision' => 3, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('match_lineup_versions', 2);
    }

    public function test_knockout_redraw_preserves_old_schedules_but_replaces_current_fixtures(): void
    {
        $this->setupCompetition('knockout', 5);
        $this->assertDatabaseCount('fixtures', 4);
        $old = DB::table('competitions')->value('current_rule_version_id');
        $f = DB::table('fixtures')->whereNotNull('home_squad_id')->whereNotNull('away_squad_id')->first();
        $this->put($this->base($f), ['kickoff' => $this->date(), 'venue' => 'Main ground', 'revision' => 0])->assertSessionHasNoErrors();
        $this->post('/committee/competitions/'.$this->competition.'/fixtures/publish', ['expected' => $this->ready()])->assertSessionHasNoErrors();
        $p = ['format' => 'knockout', 'entrant_ids' => $this->squads, 'duration' => 40, 'knockout_tie' => 'penalties', 'expected_rule_id' => $old, 'reason' => 'Committee correction', 'third_place' => false];
        $base = '/committee/competitions/'.$this->competition.'/builder';
        $this->post($base.'/publish', $p)->assertSessionHasNoErrors();
        $this->assertEquals(4, DB::table('fixtures')->whereNull('superseded_at')->count());
        $this->post($base.'/draw', ['rule_id' => DB::table('competitions')->value('current_rule_version_id')])->assertSessionHasNoErrors();
        $this->assertEquals(4, DB::table('fixtures')->whereNotNull('superseded_at')->count());
        $this->assertEquals(4, DB::table('fixtures')->whereNull('superseded_at')->count());
        $this->assertDatabaseCount('fixture_schedule_versions', 1);
        $this->put($this->base($f), ['kickoff' => $this->date(2), 'venue' => 'Main ground', 'revision' => 2, 'reason' => 'Old'])->assertSessionHasErrors('general');
    }

    public function test_large_league_list_paginates_and_publication_confirms_exact_drafts(): void
    {
        $this->setupCompetition('league', 5, 2);
        $this->assertDatabaseCount('fixtures', 20);
        $this->get('/committee/fixtures?competition='.$this->competition)->assertInertia(fn (Assert $p) => $p->component('workspace/Fixtures')->has('rows.data', 10)->where('rows.total', 20)->where('rows.current_page', 1));
        $this->get('/committee/fixtures?competition='.$this->competition.'&page=2')->assertInertia(fn (Assert $p) => $p->has('rows.data', 10)->where('rows.total', 20)->where('rows.current_page', 2));
        $rows = DB::table('fixtures')->orderBy('id')->limit(2)->get();
        foreach ($rows as $f) {
            $this->put($this->base($f), ['kickoff' => $this->date(), 'venue' => 'Pitch A', 'revision' => 0])->assertSessionHasNoErrors();
        }
        $url = '/committee/competitions/'.$this->competition.'/fixtures/publish';
        $this->post($url, ['expected' => [['id' => $rows[0]->id, 'revision' => 0]]])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('fixture_schedule_versions', 0);
        $reviewed = ['expected' => [['id' => $rows[0]->id, 'revision' => 1]]];
        $this->post($url, $reviewed)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fixture_schedule_versions', 1);
        $this->assertNull(DB::table('fixtures')->where('id', $rows[1]->id)->value('published_at'));
        $this->post($url, $reviewed)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('fixture_schedule_versions', 1);
        DB::table('fixtures')->where('id', $rows[1]->id)->update(['kickoff_at' => now()->subDay()]);
        $this->get('/committee/fixtures?competition='.$this->competition)->assertInertia(fn (Assert $p) => $p->where('counts.ready', 0)->where('counts.unscheduled', 19)->has('ready', 0));
    }

    public function test_deactivated_player_and_duplicate_selection_rejected_and_archive_locks(): void
    {
        $this->setupCompetition('league', 2);
        $f = $this->publishFixture();
        $sq = $this->squads[0];
        $url = "/my/matches/$f->id/lineups/$sq";
        $selection = array_map(fn ($id) => ['member_id' => $id, 'selection' => 'starting'], array_slice($this->members[$sq], 0, 5));
        $this->sign($this->coach);
        $duplicate = $selection;
        $duplicate[4] = $duplicate[0];
        $this->put($url, ['revision' => 0, 'submit_lineup' => true, 'selection' => $duplicate])->assertSessionHasErrors('selection.0.member_id');
        DB::table('users')->where('id', $this->player->id)->update(['is_active' => false]);
        $this->put($url, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasErrors('selection');
        $this->assertDatabaseCount('match_lineups', 0);
        DB::table('users')->where('id', $this->player->id)->update(['is_active' => true]);
        $this->put($url, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasNoErrors();
        $this->put($url, ['revision' => 1, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('match_lineup_versions', 1);
        DB::table('seasons')->where('id', $this->season)->update(['status' => 'archived']);
        $this->put($url, ['revision' => 1, 'submit_lineup' => true, 'selection' => $selection])->assertRedirect('/login');
        $this->sign($this->committee);
        $this->put($this->base($f), ['kickoff' => $this->date(2), 'venue' => 'Pitch B', 'revision' => 2, 'reason' => 'Archived'])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('match_lineup_versions', 1);
    }

    private function resultUrl(object $f): string
    {
        return "/committee/competitions/{$this->competition}/results/{$f->id}";
    }

    private function reportPayload(object $f, int $home, int $away, ?int $ph = null, ?int $pa = null): array
    {
        $players = [];
        foreach ([$f->home_squad_id, $f->away_squad_id] as $i => $sq) {
            foreach (array_slice($this->members[$sq], 0, 5) as $j => $mid) {
                $players[] = ['id' => $mid, 'participation' => 'starting', 'goals' => $j === 0 ? ($i === 0 ? $home : $away) : 0, 'own_goals' => 0, 'yellow' => 0, 'red' => 0];
            }
        }

        return ['revision' => $f->revision, 'home' => $home, 'away' => $away, 'players' => $players, 'unknown_home' => 0, 'unknown_away' => 0, 'unknown_reason' => '', 'reference' => 'Referee sheet', 'penalty_home' => $ph, 'penalty_away' => $pa, 'confirmed' => true];
    }

    public function test_official_results_only_standings_and_live_transitions(): void
    {
        $this->setupCompetition('league', 2);
        $f = $this->publishFixture();
        $url = $this->resultUrl($f);
        $this->post($url.'/start', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasErrors('general');
        $this->travel(2)->days();
        $this->sign($this->coach);
        $this->post($url.'/start', ['revision' => $f->revision, 'confirmed' => true])->assertForbidden();
        $this->sign($this->committee);
        $this->post($url.'/start', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->where('id', $f->id)->first();
        $this->post($url.'/score', ['revision' => $f->revision, 'home' => 2, 'away' => 1])->assertSessionHasNoErrors();
        $this->post($url.'/score', ['revision' => $f->revision, 'home' => 3, 'away' => 0])->assertSessionHasErrors('general');
        $this->get('/competitions/'.$this->competition.'/results-data')->assertJsonPath('fixtures.0.live_home', 2)->assertJsonPath('tables.0.rows.0.p', 0);
        $f = DB::table('fixtures')->where('id', $f->id)->first();
        $this->post($url.'/end', ['revision' => $f->revision, 'home' => 2, 'away' => 1, 'confirmed' => true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->where('id', $f->id)->first();
        $report = $this->reportPayload($f, 1, 1);
        $invalid = $report;
        $invalid['players'][0]['goals'] = 99;
        $this->post($url.'/finalize', $invalid)->assertSessionHasErrors('players');
        $this->post($url.'/draft', $report)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('match_result_versions', 0);
        $f = DB::table('fixtures')->where('id', $f->id)->first();
        $report['revision'] = $f->revision;
        $this->postJson($url.'/preview', $report)->assertOk()->assertJsonPath('tables.0.rows.0.pts', 1);
        $this->post($url.'/finalize', $report)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('match_result_versions', 1);
        $this->assertDatabaseHas('fixtures', ['id' => $f->id, 'status' => 'finalized', 'official_revision' => 1]);
        $this->get('/competitions/'.$this->competition.'/results-data')->assertJsonPath('fixtures.0.official', [1, 1])->assertJsonPath('tables.0.rows.0.p', 1)->assertJsonMissingPath('fixtures.0.report_draft');
        $f = DB::table('fixtures')->where('id', $f->id)->first();
        $report = $this->reportPayload($f, 2, 1);
        $this->post($url.'/correct', $report)->assertSessionHasErrors('reason');
        $report['reason'] = 'Referee confirmed corrected score';
        $this->post($url.'/correct', $report)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('match_result_versions', 2);
        $this->get('/competitions/'.$this->competition.'/results-data')->assertJsonPath('tables.0.rows.0.pts', 3);
        $this->get('/committee/competitions/'.$this->competition.'/results')->assertInertia(fn (Assert $p) => $p->where('rows.data.0.official', [2, 1])->where('rows.data.0.workflow_state', 'workflow_finalized'));
        $this->post('/committee/competitions/'.$this->competition.'/results/complete', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('competitions', ['id' => $this->competition, 'status' => 'completed']);
        $this->post($url.'/correct', $report)->assertSessionHasErrors('general');
    }

    public function test_group_qualification_tie_resolution_and_blocked_correction(): void
    {
        $this->setupCompetition();
        // All match schedules in this isolated fixture are already elapsed, including the downstream final.
        DB::table('fixtures')->where('competition_id', $this->competition)->update(['published_at' => now()->subDay(), 'kickoff_at' => now()->subHour(), 'venue' => 'Test ground']);
        $base = "/committee/competitions/{$this->competition}/results";
        $group = DB::table('fixtures')->where('competition_id', $this->competition)->orderBy('source_index')->get()->filter(fn ($f) => json_decode($f->source, true)['kind'] === 'group')->values();
        foreach ($group as $f) {
            $this->post($this->resultUrl($f).'/direct', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasNoErrors();
            $f = DB::table('fixtures')->where('id', $f->id)->first();
            $this->post($this->resultUrl($f).'/finalize', $this->reportPayload($f, 0, 0))->assertSessionHasNoErrors();
        }
        $projection = app(ResultProgression::class)->calculate($this->competition);
        $this->assertCount(2, $projection['tables']);
        $this->assertNull(DB::table('fixtures')->where('source_index', 4)->value('home_squad_id'));
        foreach ($projection['tables'] as $table) {
            foreach ($table['ties'] as $tie) {
                $this->post($base.'/resolve', ['key' => $table['key'], 'fingerprint' => $tie['fingerprint'], 'ranking' => array_column($tie['teams'], 'id'), 'evidence' => 'Recorded playoff outcome'])->assertSessionHasNoErrors();
            }
        }
        $final = DB::table('fixtures')->where('source_index', 4)->first();
        $this->assertNotNull($final->home_squad_id);
        $this->post($this->resultUrl($final).'/start', ['revision' => $final->revision, 'confirmed' => true])->assertSessionHasNoErrors();
        $original = DB::table('fixtures')->where('id', $group->first(fn ($g) => $g->home_squad_id === $final->home_squad_id || $g->away_squad_id === $final->home_squad_id)->id)->first();
        $report = $this->reportPayload($original, $original->home_squad_id === $final->home_squad_id ? 0 : 2, $original->home_squad_id === $final->home_squad_id ? 2 : 0);
        $report['reason'] = 'Correct score from actual report';
        $this->post($this->resultUrl($original).'/correct', $report)->assertSessionHasErrors('general');
        $this->assertDatabaseHas('fixtures', ['id' => $original->id, 'official_revision' => 1]);
        $this->assertDatabaseHas('fixtures', ['id' => $final->id, 'home_squad_id' => $final->home_squad_id, 'status' => 'live']);
        $final = DB::table('fixtures')->where('id', $final->id)->first();
        $this->post($this->resultUrl($final).'/end', ['revision' => $final->revision, 'home' => 1, 'away' => 1, 'confirmed' => true])->assertSessionHasNoErrors();
        $final = DB::table('fixtures')->where('id', $final->id)->first();
        $this->post($this->resultUrl($final).'/finalize', $this->reportPayload($final, 1, 1))->assertSessionHasErrors('penalty_home');
        $this->post($this->resultUrl($final).'/finalize', $this->reportPayload($final, 1, 1, 5, 4))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('fixtures', ['id' => $final->id, 'status' => 'finalized']);
        $this->post($base.'/complete', ['confirmed' => true])->assertSessionHasErrors('general');
    }

    public function test_result_report_actual_roster_own_goals_and_guest_privacy(): void
    {
        $this->setupCompetition('league', 3);
        $f = $this->publishFixture();
        $this->travel(2)->days();
        $url = $this->resultUrl($f);
        $this->post($url.'/direct', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->where('id', $f->id)->first();
        $report = $this->reportPayload($f, 2, 0);
        $report['players'][0]['goals'] = 0;
        $report['players'][5]['own_goals'] = 1;
        $report['unknown_home'] = 1;
        $report['unknown_reason'] = '';
        $this->post($url.'/finalize', $report)->assertSessionHasErrors('players');
        $report['unknown_reason'] = 'Referee recorded one unattributed goal';
        $other = collect($this->squads)->first(fn ($id) => ! in_array($id, [$f->home_squad_id, $f->away_squad_id], true));
        $foreign = $report;
        $foreign['players'][0]['id'] = $this->members[$other][0];
        $this->post($url.'/finalize', $foreign)->assertSessionHasErrors('players');
        $invalid = $report;
        $invalid['players'][0]['participation'] = 'none';
        $this->post($url.'/finalize', $invalid)->assertSessionHasErrors('players');
        $report['players'][] = ['id' => $this->members[$f->home_squad_id][5], 'participation' => 'none', 'goals' => 0, 'own_goals' => 0, 'yellow' => 1, 'red' => 0];
        $this->post($url.'/finalize', $report)->assertSessionHasNoErrors();
        $version = json_decode(DB::table('match_result_versions')->value('report'), true);
        $this->assertSame(1, $version['unknown_home']);
        $this->assertSame(1, $version['players'][5]['own_goals']);
        $this->assertSame('none', $version['players'][10]['participation']);
        $this->get('/competitions/'.$this->competition.'/results-data')->assertJsonMissingPath('fixtures.0.report')->assertJsonMissingPath('fixtures.0.players')->assertJsonMissing(['reference' => 'Referee sheet'])->assertJsonPath('fixtures.0.official', [2, 0]);
        $this->assertSame(1, DB::table('match_result_versions')->count());
        $records = app(\App\Services\CompetitionRecords::class)->read(DB::table('competitions')->find($this->competition));
        $this->assertSame(2, $records['total_goals']);
        $this->assertSame(0, array_sum(array_column($records['players'], 'goals')));
        $this->assertSame(10, array_sum(array_column($records['players'], 'apps')));
        $this->assertSame(1, array_sum(array_column($records['players'], 'yellow')));
        $this->assertNull($records['champion']);
    }

    public function test_four_team_group_results_and_odd_knockout_byes_complete(): void
    {
        $this->setupCompetition('group', 4);
        DB::table('fixtures')->where('competition_id', $this->competition)->update(['published_at' => now()->subDay(), 'kickoff_at' => now()->subHour(), 'venue' => 'Test ground']);
        $base = "/committee/competitions/{$this->competition}/results";
        foreach (DB::table('fixtures')->where('competition_id', $this->competition)->orderBy('source_index')->pluck('id') as $id) {
            $f = DB::table('fixtures')->where('id', $id)->first();
            $this->assertNotNull($f->home_squad_id);
            $this->assertNotNull($f->away_squad_id);
            $this->post($this->resultUrl($f).'/direct', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasNoErrors();
            $f = DB::table('fixtures')->where('id', $id)->first();
            $this->post($this->resultUrl($f).'/finalize', $this->reportPayload($f, 2, 1))->assertSessionHasNoErrors();
        }
        $this->post($base.'/complete', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('competitions', ['id' => $this->competition, 'status' => 'completed']);
        $records = app(\App\Services\CompetitionRecords::class)->read(DB::table('competitions')->find($this->competition));
        $this->assertSame([1, 2, 3, 4], array_column($records['teams'], 'rank'));
        $this->assertTrue($records['frozen']);
        $this->assertSame(12, $records['total_goals']);
        $this->assertDatabaseCount('competition_archives', 1);
    }

    public function test_odd_knockout_results_advance_bye_teams_and_complete(): void
    {
        $this->setupCompetition('knockout', 5);
        DB::table('fixtures')->where('competition_id', $this->competition)->update(['published_at' => now()->subDay(), 'kickoff_at' => now()->subHour(), 'venue' => 'Test ground']);
        $this->assertDatabaseCount('fixtures', 4);
        foreach (DB::table('fixtures')->where('competition_id', $this->competition)->orderBy('source_index')->pluck('id') as $id) {
            $f = DB::table('fixtures')->where('id', $id)->first();
            $this->assertNotNull($f->home_squad_id);
            $this->assertNotNull($f->away_squad_id);
            $this->post($this->resultUrl($f).'/direct', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasNoErrors();
            $f = DB::table('fixtures')->where('id', $id)->first();
            $this->post($this->resultUrl($f).'/finalize', $this->reportPayload($f, 1, 0))->assertSessionHasNoErrors();
        }
        $this->post("/committee/competitions/{$this->competition}/results/complete", ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('competitions', ['id' => $this->competition, 'status' => 'completed']);
        $records = app(\App\Services\CompetitionRecords::class)->read(DB::table('competitions')->find($this->competition));
        $this->assertSame([1, 2, null, null, null], array_column($records['teams'], 'rank'));
        $this->assertTrue($records['frozen']);
    }

    public function test_safe_qualification_correction_notifies_removed_team_and_keeps_schedule(): void
    {
        $this->setupCompetition('group', 4);
        DB::table('fixtures')->where('competition_id', $this->competition)->update(['published_at' => now()->subDay(), 'kickoff_at' => now()->subHour(), 'venue' => 'Test ground']);
        foreach (DB::table('fixtures')->where('source_index', '<', 2)->orderBy('source_index')->get() as $f) {
            $this->post($this->resultUrl($f).'/direct', ['revision' => $f->revision, 'confirmed' => true])->assertSessionHasNoErrors();
            $f = DB::table('fixtures')->where('id', $f->id)->first();
            $this->post($this->resultUrl($f).'/finalize', $this->reportPayload($f, 1, 0))->assertSessionHasNoErrors();
        }
        $final = DB::table('fixtures')->where('source_index', 2)->first();
        $group = DB::table('fixtures')->where('source_index', 0)->first();
        $old = $final->home_squad_id;
        $report = $this->reportPayload($group, 0, 2);
        $report['reason'] = 'Corrected official referee sheet';
        $this->postJson($this->resultUrl($group).'/preview', $report)->assertOk();
        $this->post($this->resultUrl($group).'/correct', $report)->assertSessionHasNoErrors();
        $new = DB::table('fixtures')->where('id', $final->id)->first();
        $this->assertNotEquals($old, $new->home_squad_id);
        $this->assertSame($final->kickoff_at, $new->kickoff_at);
        $this->assertSame($final->venue, $new->venue);
        $notice = DB::table('notifications')->where('source_id', $final->id)->where('title_key', 'stage5.participant_removed')->first();
        $this->assertNotNull($notice);
        $recipient = User::findOrFail($notice->recipient_id);
        $this->sign($recipient);
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->component('workspace/Dashboard')->has('matchNotices'));
        $this->post('/my/match-notices/'.$notice->id.'/read')->assertRedirect('/my/matches');
        $this->get('/my/matches/'.$final->id)->assertForbidden();
        $this->get('/my/matches/'.$group->id)->assertInertia(fn (Assert $p) => $p->where('fixture.official', [0, 2])->etc());
    }

    public function test_training_qr_and_coach_delegation_workflow(): void
    {
        $this->setupCompetition('league', 2);
        $team = (int) DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $roster = (int) DB::table('squads')->where('id', $this->squads[0])->value('current_roster_version_id');
        $data = ['team' => $team, 'title' => 'Passing drills', 'venue' => 'University ground', 'start' => now()->addMinutes(10)->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'end' => now()->addHour()->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'instructions' => 'Bring boots'];
        $this->sign($this->player);
        $this->post('/my/training', $data)->assertForbidden();
        $this->sign($this->outsider);
        $this->post('/my/training', $data)->assertForbidden();
        $this->sign($this->captain);
        $this->post('/my/training', $data)->assertSessionHasNoErrors();
        $s = DB::table('training_sessions')->first();
        $url = '/my/training/'.$s->id;
        $this->assertDatabaseCount('training_attendance', 0);
        $this->post($url.'/open', ['revision' => 0, 'roster' => $roster, 'minutes' => 10])->assertForbidden();
        $this->sign($this->coach);
        $this->post($url.'/delegate', ['revision' => 0])->assertSessionHasNoErrors();
        $this->post($url.'/open', ['revision' => 1, 'roster' => $roster, 'minutes' => 10])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('training_attendance', 8);
        $this->getJson($url.'/qr')->assertOk()->assertJsonStructure(['image', 'expires', 'server_time']);
        $this->sign($this->captain);
        $this->getJson($url.'/qr')->assertOk();
        $token = app(Training::class)->token($this->captain, (int) $s->id)['token'];
        $this->sign($this->outsider);
        $this->get($url)->assertForbidden();
        $this->post($url.'/check', ['token' => $token])->assertForbidden();
        $this->sign($this->player);
        $this->post($url.'/check', ['token' => 'invalid'])->assertSessionHasErrors('general');
        $this->post($url.'/check', ['token' => $token])->assertSessionHasNoErrors();
        $this->post($url.'/check', ['token' => $token])->assertSessionHasNoErrors();
        $this->assertEquals(1, DB::table('training_attendance')->whereNotNull('checked_in_at')->count());
        $this->get($url)->assertInertia(fn (Assert $p) => $p->component('workspace/TrainingDetail')->has('training.rows', 0)->where('training.mine.mark', null));
        $this->sign($this->coach);
        $this->post($url.'/revoke', ['revision' => 2])->assertSessionHasNoErrors();
        $this->sign($this->captain);
        $this->getJson($url.'/qr')->assertForbidden();
        $m = DB::table('training_attendance')->whereNull('checked_in_at')->first();
        $this->post($url.'/manual', ['revision' => 3, 'member' => $m->id, 'reason' => 'Camera failed'])->assertForbidden();
        $this->sign($this->coach);
        $this->post($url.'/manual', ['revision' => 3, 'member' => $m->id, 'reason' => 'Camera failed'])->assertSessionHasNoErrors();
        $this->post($url.'/close', ['revision' => 4])->assertSessionHasNoErrors();
        $this->sign($this->captain);
        $this->post($url.'/finalize', ['revision' => 5, 'marks' => [], 'confirmed' => true])->assertForbidden();
        $this->sign($this->coach);
        $this->post($url.'/finalize', ['revision' => 5, 'marks' => [], 'confirmed' => true])->assertSessionHasErrors('general');
        $rows = DB::table('training_attendance')->get();
        $marks = $rows->map(fn ($r) => ['id' => $r->id, 'mark' => $r->checked_in_at ? 'present' : 'absent'])->all();
        $this->post($url.'/finalize', ['revision' => 5, 'marks' => $marks, 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('training_attendance_versions', 1);
        $this->post($url.'/correct', ['revision' => 6, 'member' => $m->id, 'mark' => 'excused', 'reason' => 'Corrected verification', 'confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('training_attendance_versions', 2);
        $this->sign($this->player);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('training.mine.mark', 'present')->has('training.rows', 0));
        $this->sign($this->committee);
        $this->get("/committee/teams/$team/training/$s->id")->assertInertia(fn (Assert $p) => $p->has('training.rows', 0)->where('training.counts.excused', 1));
        $this->post($url.'/correct', ['revision' => 7])->assertForbidden();
    }

    public function test_training_expiry_and_removed_availability_scope(): void
    {
        $this->setupCompetition('league', 2);
        $team = (int) DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $roster = (int) DB::table('squads')->where('id', $this->squads[0])->value('current_roster_version_id');
        $this->sign($this->coach);
        $this->post('/my/training', ['team' => $team, 'title' => 'Recovery', 'venue' => 'Ground', 'start' => now()->addMinutes(10)->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'end' => now()->addHour()->timezone('Asia/Yangon')->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $s = DB::table('training_sessions')->first();
        $url = '/my/training/'.$s->id;
        $this->post($url.'/open', ['revision' => 0, 'roster' => $roster, 'minutes' => 5])->assertSessionHasNoErrors();
        $token = app(Training::class)->token($this->coach, (int) $s->id)['token'];
        $this->travel(31)->seconds();
        $this->sign($this->player);
        $this->post($url.'/check', ['token' => $token])->assertSessionHasErrors('general');
        $this->travel(6)->minutes();
        $this->post($url.'/check', ['token' => $token])->assertSessionHasErrors('general');
        $this->assertEquals(0, DB::table('training_attendance')->whereNotNull('checked_in_at')->count());
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('training.status', 'closed'));
        // Existing availability records remain historical, without an active reader or writer.
        $d = ['status' => 'limited', 'start' => now('Asia/Yangon')->toDateString(), 'end' => now('Asia/Yangon')->addDay()->toDateString(), 'revision' => 1];
        DB::table('team_availabilities')->insert(['season_team_id' => $team, 'user_id' => $this->player->id, 'status' => 'limited', 'starts_on' => $d['start'], 'ends_on' => $d['end'], 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$this->player, $this->captain, $this->coach] as $user) {
            $this->sign($user);
            $this->get("/my/training?team=$team&section=availability&status=limited")->assertInertia(fn (Assert $p) => $p->component('workspace/TrainingList')->where('section', 'upcoming')->where('status', '')->missing('availability')->missing('canAvailability')->has('rows.data', 1));
            $this->put("/my/training/team/$team/availability", [...$d, 'status' => 'available'])->assertStatus(405);
            $this->get("/my/training?team=$team&section=history")->assertInertia(fn (Assert $p) => $p->where('section', 'history')->missing('availability')->missing('canAvailability'));
        }
        $this->sign($this->outsider);
        $this->get("/my/training?team=$team&section=availability")->assertForbidden();
        $this->sign($this->committee);
        $this->get("/committee/teams/$team/training?section=availability")->assertInertia(fn (Assert $p) => $p->where('section', 'upcoming')->missing('availability')->missing('canAvailability'));
        $this->assertDatabaseHas('team_availabilities', ['season_team_id' => $team, 'user_id' => $this->player->id, 'status' => 'limited', 'revision' => 1]);
        $this->assertDatabaseCount('team_availabilities', 1);
    }

    public function test_training_schedule_notice_foreign_roster_cancel_and_archived_guards(): void
    {
        $this->setupCompetition('league', 2);
        $team = (int) DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $foreign = (int) DB::table('squads')->where('id', $this->squads[1])->value('current_roster_version_id');
        $this->sign($this->coach);
        $d = ['team' => $team, 'title' => 'Passing', 'venue' => 'Ground', 'start' => now()->addMinutes(15)->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'end' => now()->addHour()->timezone('Asia/Yangon')->format('Y-m-d\TH:i')];
        $this->post('/my/training', $d)->assertSessionHasNoErrors();
        $this->post('/my/training', $d)->assertSessionHasErrors('general');
        $s = DB::table('training_sessions')->first();
        $url = '/my/training/'.$s->id;
        $this->post($url.'/open', ['revision' => 0, 'roster' => $foreign, 'minutes' => 10])->assertSessionHasErrors('roster');
        $this->assertDatabaseCount('training_attendance', 0);
        $this->put($url, [...$d, 'revision' => 0, 'venue' => 'Other ground', 'reason' => 'Ground maintenance'])->assertSessionHasNoErrors();
        $this->put($url, [...$d, 'revision' => 0, 'venue' => 'Stale update', 'reason' => 'Old form'])->assertSessionHasErrors('general');
        $notice = DB::table('notifications')->where('recipient_id', $this->player->id)->where('source_type', 'training')->latest('id')->first();
        $this->assertNotNull($notice);
        $this->sign($this->player);
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('matchNotices.0.source', 'training'));
        $this->post('/my/training-notices/'.$notice->id.'/read')->assertRedirect($url);
        $this->sign($this->outsider);
        $this->post('/my/training-notices/'.$notice->id.'/read')->assertNotFound();
        $this->sign($this->captain);
        $this->post($url.'/cancel', ['revision' => 1, 'reason' => 'Ground unavailable'])->assertSessionHasNoErrors();
        $this->sign($this->coach);
        $this->post($url.'/open', ['revision' => 2, 'roster' => $foreign, 'minutes' => 10])->assertSessionHasErrors('general');
        DB::table('seasons')->where('id', $this->season)->update(['status' => 'archived']);
        $d['title'] = 'New training';
        $this->post('/my/training', $d)->assertRedirect('/login');
        $this->assertDatabaseCount('training_sessions', 1);
    }

    public function test_stage8_announcement_publication_revision_withdrawal_and_notification_scope(): void
    {
        $this->setupCompetition('league', 2);
        $team = (int) DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $foreign = (int) DB::table('squads')->where('id', $this->squads[1])->value('season_team_id');
        $d = ['season_id' => $this->season, 'title' => 'Ground maintenance', 'body' => 'Use the secondary ground.', 'audience' => 'selected', 'team_ids' => [$team], 'notify_public' => false, 'publish' => false, 'request_key' => (string) Str::uuid()];
        $this->sign($this->committee);
        $this->post('/announcements', $d)->assertSessionHasNoErrors();
        $a = DB::table('announcements')->first();
        $url = '/announcements/'.$a->id;
        $this->assertDatabaseHas('announcements', ['id' => $a->id, 'status' => 'draft']);
        $this->assertEquals(0, DB::table('notifications')->where('source_type', 'announcement')->count());
        $this->sign($this->player);
        $this->get($url)->assertNotFound();
        $this->sign($this->committee);
        $d['publish'] = true;
        $d['revision'] = 1;
        $this->put($url, $d)->assertSessionHasErrors('general');
        $preview = $this->postJson($url.'/preview', $d)->assertOk()->assertJsonPath('count', 9)->json();
        $d['signature'] = $preview['signature'];
        $this->put($url, $d)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('announcements', ['id' => $a->id, 'status' => 'published', 'revision' => 2]);
        $this->assertEquals(9, DB::table('notifications')->where('source_type', 'announcement')->count());
        $this->post('/announcements', $d)->assertRedirect($url);
        $this->assertDatabaseCount('announcements', 1);
        $this->sign($this->outsider);
        $this->get($url)->assertNotFound();
        $this->getJson('/notifications/feed')->assertOk()->assertJsonPath('unread', 0);
        $this->sign($this->player);
        $this->get($url)->assertOk();
        $n = DB::table('notifications')->where('source_type', 'announcement')->where('recipient_id', $this->player->id)->first();
        $this->getJson('/notifications/feed')->assertJsonPath('rows.0.context', 'Ground maintenance')->assertJsonPath('unread', 1);
        $this->post('/notifications/'.$n->id.'/open')->assertRedirect($url);
        $this->getJson('/notifications/feed')->assertJsonPath('unread', 0);
        $this->sign($this->coach);
        $this->getJson('/notifications/feed')->assertJsonPath('unread', 1);
        $this->postJson('/notifications/read-all')->assertJsonPath('unread', 0);
        $this->post('/notifications/'.$n->id.'/open')->assertNotFound();
        $this->sign($this->committee);
        $d['revision'] = 2;
        $d['body'] = 'Use the secondary ground until 1 PM.';
        $d['reason'] = 'Maintenance extended';
        $bad = $d;
        $bad['team_ids'] = [$foreign];
        $this->postJson($url.'/preview', $bad)->assertUnprocessable()->assertJsonValidationErrors('audience');
        $d['signature'] = $this->postJson($url.'/preview', $d)->assertOk()->json('signature');
        $this->put($url, $d)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('announcement_versions', 2);
        $this->assertEquals(18, DB::table('notifications')->where('source_type', 'announcement')->count());
        $this->post($url.'/close', ['revision' => 3, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($url.'/close', ['revision' => 3, 'reason' => 'Maintenance cancelled'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('announcement_versions', 3);
        $this->assertEquals(9, DB::table('notifications')->where('source_type', 'announcement')->whereNull('superseded_at')->count());
        $this->assertEquals(27, DB::table('notifications')->where('source_type', 'announcement')->count());
        $this->sign($this->player);
        $this->get($url)->assertNotFound();
        $this->getJson('/notifications/feed')->assertJsonPath('rows.0.context', __('stage8.unavailable'));
        $this->post('/notifications/'.$n->id.'/open')->assertRedirect('/notifications?unavailable=1');
        $this->sign($this->committee);
        $this->get($url)->assertOk();
    }

    public function test_stage8_team_notice_and_archived_season_guards(): void
    {
        $this->setupCompetition('league', 2);
        $team = (int) DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $foreign = (int) DB::table('squads')->where('id', $this->squads[1])->value('season_team_id');
        $d = ['season_id' => $this->season, 'title' => 'Training update', 'body' => 'Meet at the side pitch.', 'audience' => 'selected', 'team_ids' => [$team], 'notify_public' => false, 'publish' => true, 'request_key' => (string) Str::uuid()];
        $this->sign($this->player);
        $this->postJson('/announcements/preview', $d)->assertForbidden();
        $this->sign($this->coach);
        $bad = $d;
        $bad['team_ids'] = [$foreign];
        $this->postJson('/announcements/preview', $bad)->assertForbidden();
        $bad = $d;
        $bad['audience'] = 'public';
        $this->postJson('/announcements/preview', $bad)->assertForbidden();
        $d['signature'] = $this->postJson('/announcements/preview', $d)->assertOk()->assertJsonPath('count', 8)->json('signature');
        $this->post('/announcements', $d)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('announcements', 1);
        $this->assertEquals(8, DB::table('notifications')->where('source_type', 'announcement')->count());
        $this->sign($this->outsider);
        $this->get('/announcements/'.DB::table('announcements')->value('id'))->assertNotFound();
        $this->sign($this->committee);
        $public = $d;
        $public['audience'] = 'public';
        $public['team_ids'] = [];
        $public['request_key'] = (string) Str::uuid();
        $public['signature'] = $this->postJson('/announcements/preview', $public)->assertOk()->assertJsonPath('count', 0)->json('signature');
        $this->post('/announcements', $public)->assertSessionHasNoErrors();
        $this->assertEquals(8, DB::table('notifications')->where('source_type', 'announcement')->count());
        $this->assertDatabaseHas('announcements', ['audience' => 'public', 'status' => 'published']);
        DB::table('seasons')->where('id', $this->season)->update(['status' => 'archived']);
        $d['request_key'] = (string) Str::uuid();
        $this->postJson('/announcements/preview', $d)->assertUnprocessable()->assertJsonValidationErrors('general');
        $this->sign($this->coach);
        $this->get('/notifications')->assertRedirect('/login');
    }

    public function test_stage8_private_channel_authorization_and_durable_deduplication(): void
    {
        $this->setupCompetition('league', 2);
        $this->sign($this->player);
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => 'test-app', 'broadcasting.connections.reverb.options.host' => '127.0.0.1', 'broadcasting.connections.reverb.options.port' => 8080, 'broadcasting.connections.reverb.options.scheme' => 'http']);
        require base_path('routes/channels.php');
        $chan = 'private-notices.'.$this->player->id.'.'.$this->player->auth_version;
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $chan])->assertOk()->assertJsonStructure(['auth']);
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-notices.'.$this->coach->id.'.'.$this->coach->auth_version])->assertForbidden();
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-notices.'.$this->player->id.'.99999'])->assertForbidden();
        config(['broadcasting.default' => 'null']);
        $row = ['recipient_id' => $this->player->id, 'event_key' => 'regression:duplicate', 'source_type' => 'unknown', 'source_id' => 1, 'title_key' => 'stage8.notification', 'created_at' => now()];
        app(NoticeCenter::class)->record($row);
        app(NoticeCenter::class)->record($row);
        $this->assertEquals(1, DB::table('notifications')->where('event_key', 'regression:duplicate')->count());
        $this->getJson('/notifications/feed')->assertJsonPath('unread', 1)->assertJsonPath('rows.0.context', __('stage8.unavailable'));
    }

    public function test_stage8_captain_notice_revocation_and_all_season_audience(): void
    {
        $this->setupCompetition('league', 2);
        $team = (int) DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $d = ['season_id' => $this->season, 'title' => 'Captain notice', 'body' => 'Meet at the side pitch.', 'audience' => 'selected', 'team_ids' => [$team], 'notify_public' => false, 'publish' => true, 'request_key' => (string) Str::uuid()];
        $this->sign($this->captain);
        $d['signature'] = $this->postJson('/announcements/preview', $d)->assertOk()->assertJsonPath('count', 8)->json('signature');
        $this->post('/announcements', $d)->assertSessionHasNoErrors();
        $a = DB::table('announcements')->first();
        DB::table('team_assignments')->where('user_id', $this->captain->id)->where('kind', 'captain')->update(['active_slot' => null, 'revoked_at' => now()]);
        $this->get('/announcements/'.$a->id.'/edit')->assertNotFound();
        $d['request_key'] = (string) Str::uuid();
        $this->postJson('/announcements/preview', $d)->assertForbidden();
        $this->sign($this->committee);
        $d['audience'] = 'all';
        $d['team_ids'] = [];
        $d['title'] = 'All team notice';
        $d['signature'] = $this->postJson('/announcements/preview', $d)->assertOk()->assertJsonPath('count', 17)->json('signature');
        $this->post('/announcements', $d)->assertSessionHasNoErrors();
        $this->assertEquals(25, DB::table('notifications')->where('source_type', 'announcement')->count());
        $d['audience'] = 'public';
        $d['notify_public'] = true;
        $d['request_key'] = (string) Str::uuid();
        $d['title'] = 'Public announcement with notice';
        $d['signature'] = $this->postJson('/announcements/preview', $d)->assertOk()->assertJsonPath('count', 17)->json('signature');
        $this->post('/announcements', $d)->assertSessionHasNoErrors();
        $this->assertEquals(42, DB::table('notifications')->where('source_type','announcement')->count());
    }

    public function test_lineup_notice_identity_scope_and_stale_links(): void
    {
        $this->setupCompetition('league', 2);
        $f = $this->publishFixture();
        $a = $this->squads[0];
        $b = $this->squads[1];
        $teamB = DB::table('squads')->where('id', $b)->value('season_team_id');
        $coachB = User::factory()->create(['role' => 'coach', 'season_id' => $this->season]);
        DB::table('team_assignments')->insert(['season_team_id' => $teamB, 'user_id' => $coachB->id, 'kind' => 'coach', 'granted_by' => $this->committee->id, 'starts_at' => now()]);
        $inactiveCommittee = User::factory()->create(['role' => 'committee', 'is_active' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $notices = fn () => DB::table('notifications')->where('source_id', $f->id)->whereIn('title_key', ['stage4.lineup_submitted', 'stage4.lineup_updated']);
        $selection = fn ($sq) => array_map(fn ($id) => ['member_id' => $id, 'selection' => 'starting'], array_slice($this->members[$sq], 0, 5));
        $urlA = "/my/matches/$f->id/lineups/$a";
        $urlB = "/my/matches/$f->id/lineups/$b";
        $this->sign($this->captain);
        $this->put($urlA, ['revision' => 0, 'submit_lineup' => true, 'selection' => array_slice($selection($a), 0, 4)])->assertSessionHasErrors('selection');
        $this->assertEquals(0, $notices()->count());
        $this->put($urlA, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection($a)])->assertSessionHasNoErrors();
        $this->assertEquals(1, $notices()->where('recipient_id', $this->committee->id)->count());
        $this->assertEquals(0, $notices()->where('recipient_id', $coachB->id)->count());
        $this->put($urlA, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection($a)])->assertSessionHasErrors('general');
        $this->put($urlA, ['revision' => 1, 'submit_lineup' => true, 'selection' => $selection($a)])->assertSessionHasNoErrors();
        $this->assertEquals(1, $notices()->where('recipient_id', $this->committee->id)->count());
        $this->sign($coachB);
        $this->put($urlB, ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection($b)])->assertSessionHasNoErrors();
        $received = $notices()->where('recipient_id', $this->committee->id)->get();
        $this->assertCount(2, $received);
        $this->assertEquals([1, 1], $received->pluck('source_revision')->all());
        $this->assertCount(2, $received->pluck('event_key')->unique());
        $this->assertEquals(1, $notices()->where('recipient_id', $coachB->id)->count());
        $this->assertEquals(1, $notices()->where('recipient_id', $this->coach->id)->count());
        $this->assertEquals(0, $notices()->whereIn('recipient_id', [$inactiveCommittee->id, $admin->id, $this->outsider->id])->count());
        $this->post('/notifications/'.$received[0]->id.'/open')->assertNotFound();
        $this->sign($this->committee);
        $this->get("/committee/competitions/$this->competition")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.next_action', 'workflow_waiting')->where('competitionWorkspace.lineups_submitted', 2)->where('competitionWorkspace.next_lineups', 2));
        $this->get("/committee/competitions/$this->competition/results/$f->id")->assertInertia(fn (Assert $p) => $p->where('fixture.workflow_state', 'workflow_waiting')->where('fixture.home_lineup_submitted', true)->where('fixture.away_lineup_submitted', true)->where('fixture.can_start', false));
        $target = "/committee/competitions/$this->competition/fixtures/$f->id";
        foreach ($received as $notice) {
            $payload = json_decode($notice->safe_payload_json, true);
            $description = app(NoticeCenter::class)->target($this->committee, $notice);
            $name = $payload['squad_id'] === $a ? 'Class 1' : 'Class 2';
            $this->assertStringStartsWith($name.' · ', $description['context']);
            $this->post('/notifications/'.$notice->id.'/open')->assertRedirect($target);
        }
        $this->get($target)->assertInertia(fn (Assert $p) => $p->where('lineups.0.editable', false)->where('lineups.1.editable', false));
        $this->sign($this->captain);
        $changed = $selection($a);
        $changed[4]['member_id'] = $this->members[$a][5];
        $this->put($urlA, ['revision' => 1, 'submit_lineup' => true, 'selection' => $changed])->assertSessionHasNoErrors();
        $this->assertEquals(3, $notices()->where('recipient_id', $this->committee->id)->count());
        DB::table('fixtures')->where('id', $f->id)->update(['superseded_at' => now()]);
        $this->sign($this->committee);
        $this->post('/notifications/'.$received[0]->id.'/open')->assertRedirect('/notifications?unavailable=1');
    }

    public function test_public_notice_uses_current_roster_and_requires_fresh_recipient_preview(): void
    {
        $this->setupCompetition('league', 2);
        $team = DB::table('squads')->where('id', $this->squads[0])->value('season_team_id');
        $canonical = DB::table('squads')->insertGetId(['season_team_id' => $team, 'scope_key' => 'team:'.$team, 'context' => 'internal', 'status' => 'registered']);
        $version = DB::table('roster_versions')->insertGetId(['squad_id' => $canonical, 'version_no' => 1, 'status' => 'approved', 'decided_by' => $this->committee->id, 'decided_at' => now()]);
        DB::table('squads')->where('id', $canonical)->update(['current_roster_version_id' => $version, 'published_roster_version_id' => $version]);
        $m = DB::table('roster_members')->where('id', $this->members[$this->squads[0]][0])->first();
        DB::table('roster_members')->insert(['roster_version_id' => $version, 'player_id' => $m->player_id, 'display_name_snapshot' => $m->display_name_snapshot, 'class_label_snapshot' => $m->class_label_snapshot, 'jersey_number' => $m->jersey_number, 'position' => $m->position]);
        $this->sign($this->committee);
        $data = ['season_id' => $this->season, 'title' => 'Public update', 'body' => 'Use the other ground.', 'audience' => 'public', 'team_ids' => [], 'notify_public' => true, 'publish' => true, 'request_key' => (string) Str::uuid()];
        $data['signature'] = $this->postJson('/announcements/preview', $data)->assertOk()->assertJsonPath('count', 10)->json('signature');
        DB::table('users')->where('id', $this->coach->id)->update(['is_active' => false]);
        $this->post('/announcements', $data)->assertSessionHasErrors('general');
        $this->assertDatabaseCount('announcements', 0);
        $data['signature'] = $this->postJson('/announcements/preview', $data)->assertOk()->assertJsonPath('count', 9)->json('signature');
        $this->post('/announcements', $data)->assertSessionHasNoErrors();
        $notice = fn () => DB::table('notifications')->where('source_type', 'announcement');
        $this->assertEquals(9, $notice()->count());
        $this->assertEquals(0, $notice()->whereIn('recipient_id', [$this->player->id, $this->coach->id, $this->committee->id, $this->outsider->id])->count());
        $this->post('/announcements', $data)->assertSessionHasNoErrors();
        $this->assertEquals(9, $notice()->count());
        $data['request_key'] = (string) Str::uuid();
        $data['notify_public'] = false;
        $data['signature'] = $this->postJson('/announcements/preview', $data)->assertOk()->assertJsonPath('count', 0)->json('signature');
        $this->post('/announcements', $data)->assertSessionHasNoErrors();
        $this->assertEquals(9, $notice()->count());
        $this->assertDatabaseCount('announcements', 2);
    }
    public function test_public_history_uses_official_completed_records_and_public_award_consent(): void
    {
        $this->setupCompetition('league', 2);
        $id = $this->competition;
        $season = $this->season;
        $base = "/committee/competitions/$id";
        $url = "/history/competitions/$id";
        $this->get($url)->assertNotFound();
        $this->get('/history')->assertInertia(fn (Assert $p) => $p->has('competitions', 0));
        $fixture = $this->publishFixture();
        $this->travel(2)->days();
        $this->post($this->resultUrl($fixture).'/direct', ['revision' => $fixture->revision, 'confirmed' => true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->find($fixture->id);
        $this->post($this->resultUrl($f).'/finalize', $this->reportPayload($f, 3, 1))->assertSessionHasNoErrors();
        $this->post($base.'/results/complete', ['confirmed' => true])->assertSessionHasNoErrors();
        DB::table('roster_versions')->where('status', 'approved')->update(['published_at' => now()]);
        $member = $this->members[$f->home_squad_id][0];
        $other = $this->members[$f->home_squad_id][1];
        $this->post($base.'/awards', ['category' => 'best_forward', 'recipient' => $member, 'publish' => true, 'note' => 'PRIVATE NOTE'])->assertSessionHasNoErrors();
        $this->post($base.'/awards', ['category' => 'best_midfielder', 'recipient' => $other, 'publish' => false])->assertSessionHasNoErrors();
        $this->post($base.'/awards', ['category' => 'best_defender', 'recipient' => $other, 'publish' => true])->assertSessionHasNoErrors();
        $withdraw = DB::table('season_awards')->where('category', 'best_defender')->first();
        $this->post($base.'/awards/'.$withdraw->id.'/withdraw', ['revision' => $withdraw->revision, 'reason' => 'PRIVATE REASON'])->assertSessionHasNoErrors();
        $m = DB::table('roster_members')->find($member);
        $squad = DB::table('squads')->where('id', $f->home_squad_id)->first();
        $canonical = DB::table('squads')->insertGetId(['season_team_id'=>$squad->season_team_id,'scope_key'=>'team:'.$squad->season_team_id,'context'=>'internal','status'=>'registered']);
        $rv = DB::table('roster_versions')->insertGetId(['squad_id'=>$canonical,'version_no'=>1,'status'=>'approved']);
        DB::table('squads')->where('id',$canonical)->update(['current_roster_version_id'=>$rv]);
        $cm = DB::table('roster_members')->insertGetId(['roster_version_id'=>$rv,'player_id'=>$m->player_id,'display_name_snapshot'=>$m->display_name_snapshot,'class_label_snapshot'=>$m->class_label_snapshot,'jersey_number'=>$m->jersey_number,'position'=>$m->position]);
        $this->post("/committee/seasons/$season/awards", ['category'=>'best_goalkeeper','recipient'=>$cm,'publish'=>true])->assertSessionHasNoErrors();
        $empty = DB::table('seasons')->insertGetId(['name'=>'Empty year','starts_on'=>now()->addYear()->toDateString(),'ends_on'=>now()->addYears(2)->toDateString(),'status'=>'registration']);
        auth()->logout();
        $this->get('/history')->assertInertia(fn (Assert $p) => $p->component('PublicHistory')->where('season.id',$season)->has('competitions',1)->where('competitions.0.final',null)->has('awards',1)->where('awards.0.category','best_goalkeeper'));
        $this->get('/history?season='.$empty)->assertInertia(fn (Assert $p) => $p->has('competitions',0)->has('awards',0));
        $this->get('/history?season[]=1')->assertNotFound();
        $this->get($url)->assertInertia(fn (Assert $p) => $p->component('PublicHistory')->where('record.format','league')->where('record.final',null)->has('record.placements',2)->has('awards',1)->where('awards.0.category','best_forward')->missing('awards.0.note')->missing('awards.0.player_id')->missing('record.players'))->assertDontSee('PRIVATE NOTE')->assertDontSee('PRIVATE REASON');
        DB::table('player_profiles')->where('id',$m->player_id)->update(['publication_allowed'=>false]);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->has('awards',0));
        $this->get('/history?season='.$season)->assertInertia(fn (Assert $p) => $p->has('awards',0));
        DB::table('player_profiles')->where('id',$m->player_id)->update(['publication_allowed'=>true]);
        DB::table('roster_members')->where('id',$member)->update(['public_publishable'=>false]);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->has('awards',0));
        $this->get('/history?season='.$season)->assertInertia(fn (Assert $p) => $p->has('awards',0));
        DB::table('roster_members')->where('id',$member)->update(['public_publishable'=>true]);
        $this->sign($this->committee);
        $this->post("/committee/seasons/$season/archive")->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('season.archived',true)->has('awards',1));
        $this->assertDatabaseCount('competition_archives', 1);
        $this->travelBack();
    }

    public function test_stage9_official_records_award_lifecycle_and_season_archive(): void
    {
        $this->setupCompetition('league', 2);
        $base = "/committee/competitions/{$this->competition}";
        $this->get($base.'/records')->assertInertia(fn (Assert $p) => $p->where('records.total_goals', 0)->where('records.champion', null)->where('canManage', false)->has('records.teams', 2));
        $fixture = $this->publishFixture();
        $this->post($base.'/awards', ['category' => 'best_forward', 'recipient' => $this->members[$fixture->home_squad_id][0], 'publish' => true])->assertSessionHasErrors('general');
        $this->travel(2)->days();
        $url = $this->resultUrl($fixture);
        $this->post($url.'/direct', ['revision' => $fixture->revision, 'confirmed' => true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->find($fixture->id);
        $this->post($url.'/finalize', $this->reportPayload($f, 1, 0))->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->find($fixture->id);
        $r = $this->reportPayload($f, 2, 1);
        $r['reason'] = 'Official referee correction';
        $this->post($url.'/correct', $r)->assertSessionHasNoErrors();
        $this->get($base.'/records?tab=players')->assertInertia(fn (Assert $p) => $p->where('records.total_goals', 3)->where('players.total', 16)->has('players.data', 10)->where('players.data.0.goals', 2)->where('players.data.0.apps', 1));
        $this->post($base.'/results/complete', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('competition_archives', 1);
        $frozen = json_decode(DB::table('competition_archives')->value('records_json'), true);
        $refs = json_decode(DB::table('competition_archives')->value('references_json'), true);
        $this->assertSame((int) DB::table('match_result_versions')->where('fixture_id', $f->id)->where('revision', 2)->value('id'), $refs['result_versions'][$f->id]);
        $this->assertSame([1, 2], array_column($frozen['teams'], 'rank'));
        $this->get($base.'/records')->assertInertia(fn (Assert $p) => $p->where('records.frozen', true)->where('records.total_goals', 3)->where('canManage', true));
        $member = $this->members[$f->home_squad_id][0];
        $input = ['category' => 'best_forward', 'recipient' => $member, 'publish' => false, 'note' => 'Committee selection'];
        $this->sign($this->coach);
        $this->get($base.'/records')->assertForbidden();
        $this->post($base.'/awards', $input)->assertForbidden();
        $this->sign($this->committee);
        $this->post($base.'/awards', [...$input, 'category' => 'first_prize'])->assertSessionHasErrors('category');
        $this->post($base.'/awards', [...$input, 'recipient' => 999999])->assertSessionHasErrors('recipient');
        $this->post($base.'/awards', $input)->assertSessionHasNoErrors();
        $award = DB::table('season_awards')->first();
        $this->assertSame('draft', $award->status);
        $this->post($base.'/awards', $input)->assertSessionHasErrors('recipient');
        $service = app(\App\Services\AwardRecords::class);
        $this->assertSame([], $service->published($this->season, $this->competition));
        $this->post($base.'/awards/'.$award->id.'/publish', ['revision' => 99])->assertSessionHasErrors('general');
        $this->post($base.'/awards/'.$award->id.'/publish', ['revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame('best_forward', $service->published($this->season, $this->competition)[0]['category']);
        $this->post($base.'/awards/'.$award->id.'/withdraw', ['revision' => 2])->assertSessionHasErrors('reason');
        $this->post($base.'/awards/'.$award->id.'/withdraw', ['revision' => 2, 'reason' => 'Selection corrected'])->assertSessionHasNoErrors();
        $this->assertSame([], $service->published($this->season, $this->competition));
        $this->post($base.'/awards', [...$input, 'publish' => true])->assertSessionHasNoErrors();
        $this->post($base.'/awards', [...$input, 'category' => 'best_goalkeeper'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('season_awards', 3);
        $this->get($base.'/records?tab=awards')->assertInertia(fn (Assert $p) => $p->has('awards', 3)->where('recordsCopy.best_forward', 'Best Forward'));
        // Legacy pre-migration completed competition: dry run does not write, apply is idempotent.
        DB::table('competition_archives')->where('competition_id', $this->competition)->delete();
        $this->artisan('football:backfill-archives')->assertExitCode(0);
        $this->assertDatabaseCount('competition_archives', 0);
        $this->artisan('football:backfill-archives --apply')->assertExitCode(0);
        $this->artisan('football:backfill-archives --apply')->assertExitCode(0);
        $this->assertDatabaseCount('competition_archives', 1);
        // Whole-season awards use the distinct canonical approved season roster.
        $m = DB::table('roster_members')->find($member);
        $teamId = DB::table('squads')->where('id', $f->home_squad_id)->value('season_team_id');
        $canonical = DB::table('squads')->insertGetId(['season_team_id'=>$teamId,'scope_key'=>'team:'.$teamId,'context'=>'internal','status'=>'registered']);
        $rv = DB::table('roster_versions')->insertGetId(['squad_id'=>$canonical,'version_no'=>1,'status'=>'approved']);
        DB::table('squads')->where('id',$canonical)->update(['current_roster_version_id'=>$rv]);
        $canonicalMember = DB::table('roster_members')->insertGetId(['roster_version_id'=>$rv,'player_id'=>$m->player_id,'display_name_snapshot'=>$m->display_name_snapshot,'class_label_snapshot'=>$m->class_label_snapshot,'jersey_number'=>$m->jersey_number,'position'=>$m->position]);
        $this->post('/committee/seasons/'.$this->season.'/awards', [...$input, 'recipient'=>$canonicalMember, 'publish'=>true])->assertSessionHasNoErrors();
        $this->assertCount(1, $service->published($this->season, null));
        $this->assertCount(1, $service->published($this->season, $this->competition));
        $frozen = json_decode(DB::table('competition_archives')->value('records_json'), true);

        $this->post('/committee/seasons/'.$this->season.'/archive')->assertSessionHasNoErrors();
        $this->get($base.'/records?tab=awards&from=season')->assertInertia(fn (Assert $p) => $p->where('canManage', false)->has('awards', 1)->where('back', '/committee/seasons/'.$this->season.'/records'));
        $this->post($base.'/awards', $input)->assertSessionHasErrors('general');
        $this->get('/committee/seasons/'.$this->season.'/records')->assertInertia(fn (Assert $p) => $p->where('season.status', 'archived')->has('competitions', 1));
        $this->assertDatabaseCount('competition_archives', 1);
        $this->assertSame($frozen, json_decode(DB::table('competition_archives')->value('records_json'), true));
        $this->assertFalse($this->player->fresh()->is_active);
        $this->travelBack();
    }


    public function test_public_news_filters_paginates_and_respects_publish_edit_withdraw(): void
    {
        $this->setupCompetition('league', 2);
        $season = $this->season;
        $old = DB::table('seasons')->insertGetId(['name'=>'Past academic year','starts_on'=>now()->subYears(2)->toDateString(),'ends_on'=>now()->subYear()->toDateString(),'status'=>'archived']);
        $this->get('/news')->assertInertia(fn (Assert $p) => $p->component('PublicNews')->where('total',0)->has('rows',0));
        $data = ['season_id'=>$season,'title'=>'Official fixtures','body'=>"Original text\n\nSecond paragraph <script>alert(1)</script>",'audience'=>'public','team_ids'=>[],'notify_public'=>false,'publish'=>false,'request_key'=>(string) Str::uuid()];
        $this->post('/announcements',$data)->assertSessionHasNoErrors();
        $a = DB::table('announcements')->first();
        $url = "/news/$a->id";
        $this->get($url)->assertNotFound();
        $data['publish'] = true;
        $data['revision'] = 1;
        $data['signature'] = $this->postJson("/announcements/$a->id/preview",$data)->assertOk()->json('signature');
        $this->put("/announcements/$a->id",$data)->assertSessionHasNoErrors();
        $insert = function ($title,$audience,$status,$sid,$published,$withdrawn=null) {
            return DB::table('announcements')->insertGetId(['season_id'=>$sid,'author_id'=>$this->committee->id,'request_key'=>(string) Str::uuid(),'title'=>$title,'body'=>'Notice details','audience'=>$audience,'team_ids'=>'[]','status'=>$status,'published_at'=>$published,'withdrawn_at'=>$withdrawn,'reason'=>'PRIVATE REASON']);
        };
        $private = $insert('Private team only','selected','published',$season,now());
        $all = $insert('All teams only','all','published',$season,now());
        $draft = $insert('Public draft','public','draft',$season,null);
        $withdrawn = $insert('Withdrawn public','public','withdrawn',$season,now(),now());
        $future = $insert('Future public','public','published',$season,now()->addDay());
        $hidden = $insert('Null published date','public','published',$season,null);
        $past = $insert('Archived announcement','public','published',$old,now()->subYear());
        for ($i=1;$i<=11;$i++) $insert('Public item '.$i,'public','published',$season,now()->subMinute());
        auth()->logout();
        $this->get('/news')->assertInertia(fn (Assert $p) => $p->component('PublicNews')->where('total',13)->where('lastPage',2)->has('rows',10)->where('rows.0.id',(int)$a->id)->missing('rows.0.body')->missing('rows.0.reason')->missing('rows.0.author_id'));
        $this->get('/news?page=2')->assertInertia(fn (Assert $p) => $p->has('rows',3)->where('filters.page',2)->where('rows.2.id',$past));
        $this->get('/news?season='.$old)->assertInertia(fn (Assert $p) => $p->has('rows',1)->where('rows.0.id',$past));
        $this->get('/news?search=Second%20paragraph')->assertInertia(fn (Assert $p) => $p->has('rows',1)->where('rows.0.id',(int)$a->id));
        $this->get('/news?search=%25')->assertInertia(fn (Assert $p) => $p->has('rows',0));
        $this->get('/news?season[]=1')->assertNotFound();
        $this->get('/news?search[]=x')->assertNotFound();
        foreach ([$private,$all,$draft,$withdrawn,$future,$hidden] as $id) $this->get("/news/$id")->assertNotFound();
        $this->get($url.'?search=fixtures&page=2')->assertInertia(fn (Assert $p) => $p->component('PublicNews')->where('filters.search','fixtures')->where('filters.page',2)->where('article.body',$data['body'])->missing('article.author_id')->missing('article.reason')->has('related',3));
        $this->getJson('/match-center/feed')->assertJsonPath('news.0.id',(int)$a->id)->assertJsonMissing(['title'=>'Private team only']);
        $this->sign($this->committee);
        $data['revision']=2;$data['title']='Revised official fixtures';$data['body']='Updated schedule';$data['reason']='PRIVATE EDIT REASON';
        $data['signature']=$this->postJson("/announcements/$a->id/preview",$data)->assertOk()->json('signature');
        $this->put("/announcements/$a->id",$data)->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('article.title','Revised official fixtures')->where('article.body','Updated schedule')->missing('article.reason'));
        $this->sign($this->committee);
        $this->post("/announcements/$a->id/close",['revision'=>3,'reason'=>'PRIVATE WITHDRAW REASON'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($url)->assertNotFound();
        $this->get('/news')->assertInertia(fn (Assert $p) => $p->where('total',12)->where('rows.0.title','Public item 11'));
        $this->getJson('/match-center/feed')->assertJsonMissing(['title'=>'Revised official fixtures']);
    }

    public function test_public_home_only_projects_published_matches_and_announcements(): void
    {
        $this->getJson('/match-center/feed')->assertOk()->assertJsonPath('state', 'empty')->assertJsonCount(0, 'fixtures');
        $this->setupCompetition('league', 4);
        $this->getJson('/match-center/feed')->assertJsonPath('state', 'waiting')->assertJsonCount(0, 'fixtures');
        $f = $this->publishFixture();
        $now = now();
        foreach (['public' => 'Public notice', 'selected' => 'Private notice'] as $audience => $title) {
            DB::table('announcements')->insert(['season_id' => $this->season, 'author_id' => $this->committee->id, 'request_key' => (string) Str::uuid(), 'title' => $title, 'body' => 'Notice', 'audience' => $audience, 'team_ids' => '[]', 'status' => 'published', 'published_at' => $now]);
        }
        $this->post('/logout');
        $upcoming = $this->getJson('/match-center/feed')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'upcoming')->assertJsonPath('featured.id', $f->id)
            ->assertJsonPath('featured.score', null)->assertJsonCount(1, 'fixtures')->assertJsonCount(1, 'news')
            ->assertJsonPath('news.0.title', 'Public notice')->assertJsonMissing(['title' => 'Private notice']);
        $this->assertArrayNotHasKey('home_lineup_submitted', $upcoming->json('featured'));
        DB::table('fixtures')->where('id', $f->id)->update(['status' => 'live', 'live_home' => 2, 'live_away' => 1]);
        $this->getJson('/match-center/feed')->assertJsonPath('state', 'live')->assertJsonPath('featured.score', [2, 1])
            ->assertJsonPath('tables.0.rows.0.pts', 0);
        DB::table('fixtures')->where('id', $f->id)->update(['status' => 'awaiting_result']);
        $this->getJson('/match-center/feed')->assertJsonPath('state', 'pending')->assertJsonPath('featured.score', [2, 1]);
        DB::table('fixtures')->where('id', $f->id)->update(['superseded_at' => now()]);
        $this->getJson('/match-center/feed')->assertJsonPath('state', 'waiting')->assertJsonCount(0, 'fixtures');
        $this->get('/')->assertInertia(fn (Assert $p) => $p->component('PublicHome')->where('matchCenter.state', 'waiting'));
    }

    public function test_public_hub_knockout_bracket_progression_and_private_schedule(): void
    {
        $this->setupCompetition('knockout', 8);
        $url = '/competitions/'.$this->competition;
        $this->get($url)->assertInertia(fn (Assert $p) => $p->component('PublicCompetitionHub')->where('mode','detail')->where('payload.competition.teams',8)->has('payload.bracket.nodes',7));
        $this->get('/competitions')->assertInertia(fn (Assert $p) => $p->where('payload.current.id',$this->competition)->has('payload.other',0)->has('payload.completed',0));
        $this->getJson($url.'/feed')->assertOk()->assertJsonPath('bracket.root',6)->assertJsonCount(0,'matches')->assertJsonPath('bracket.nodes.0.kickoff',null);
        $f = DB::table('fixtures')->where('competition_id',$this->competition)->orderBy('source_index')->first();
        DB::table('fixtures')->where('id',$f->id)->update(['kickoff_at'=>now()->subHour(),'venue'=>'PRIVATE DRAFT VENUE']);
        $this->getJson($url.'/feed')->assertJsonCount(0,'matches')->assertJsonMissing(['venue'=>'PRIVATE DRAFT VENUE'])->assertJsonPath('bracket.nodes.0.kickoff',null);
        DB::table('fixtures')->where('id',$f->id)->update(['published_at'=>now()->subDay(),'venue'=>'Public ground']);
        $this->post($this->resultUrl($f).'/start',['revision'=>$f->revision,'confirmed'=>true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->find($f->id);
        $this->post($this->resultUrl($f).'/score',['revision'=>$f->revision,'home'=>1,'away'=>1])->assertSessionHasNoErrors();
        $this->getJson($url.'/feed')->assertJsonPath('bracket.nodes.0.score',[1,1])->assertJsonPath('bracket.nodes.0.winner',null)->assertJsonPath('bracket.nodes.4.home.name',null)->assertJsonMissingPath('matches.0.report_draft');
        $f = DB::table('fixtures')->find($f->id);
        $this->post($this->resultUrl($f).'/end',['revision'=>$f->revision,'home'=>1,'away'=>1,'confirmed'=>true])->assertSessionHasNoErrors();
        $f = DB::table('fixtures')->find($f->id);
        $this->post($this->resultUrl($f).'/finalize',$this->reportPayload($f,1,1,4,3))->assertSessionHasNoErrors();
        $response = $this->getJson($url.'/feed')->assertJsonPath('bracket.nodes.0.status','finalized')->assertJsonPath('bracket.nodes.0.penalties',[4,3])->assertJsonPath('bracket.nodes.4.home.from',0)->assertJsonMissingPath('matches.0.home_lineup_submitted');
        $this->assertSame($response->json('bracket.nodes.0.winner'),$response->json('bracket.nodes.4.home.name'));
        $this->assertNotNull($response->json('bracket.nodes.0.winner'));
        $this->post('/logout');
        $this->getJson('/matches/feed')->assertOk()->assertJsonCount(1,'matches')->assertJsonPath('matches.0.score',[1,1]);
        $this->getJson('/competitions/999999/feed')->assertNotFound();
    }

    public function test_public_hub_group_and_league_format_projections(): void
    {
        $this->get('/competitions')->assertInertia(fn (Assert $p) => $p->component('PublicCompetitionHub')->where('payload.current',null)->has('payload.completed',0));
        $this->getJson('/matches/feed')->assertOk()->assertJsonCount(0,'matches');
        $this->setupCompetition('group',5);
        $url = '/competitions/'.$this->competition.'/feed';
        $this->getJson($url)->assertOk()->assertJsonCount(2,'groups')->assertJsonCount(2,'tables')->assertJsonCount(2,'bracket.nodes')->assertJsonPath('bracket.root',4)->assertJsonPath('bracket.nodes.0.home.name',null)->assertJsonPath('bracket.nodes.0.home.rank',1)->assertJsonPath('bracket.nodes.1.third',true);
        DB::table('competitions')->where('id',$this->competition)->update(['status'=>'completed']);
        $this->get('/competitions')->assertInertia(fn (Assert $p) => $p->where('payload.current',null)->has('payload.completed',1));
    }

    public function test_public_hub_league_does_not_invent_bracket(): void
    {
        $this->setupCompetition('league',4);
        $this->getJson('/competitions/'.$this->competition.'/feed')->assertOk()->assertJsonCount(0,'bracket.nodes')->assertJsonCount(1,'tables')->assertJsonCount(0,'matches');
        $this->get('/matches')->assertInertia(fn (Assert $p) => $p->component('PublicCompetitionHub')->where('mode','matches')->has('payload.options',1)->where('payload.selected',$this->competition));
    }

    public function test_public_lineup_control_kickoff_permission_privacy_and_withdrawal(): void
    {
        $this->setupCompetition('league', 2);
        $f=$this->publishFixture();
        DB::table('roster_versions')->whereIn('squad_id',$this->squads)->update(['published_at'=>now()]);
        $sq=$this->squads[0];
        $line="/my/matches/$f->id/lineups/$sq";
        $release="/committee/competitions/{$this->competition}/fixtures/{$f->id}/public-lineups";
        $feed="/matches/{$f->id}/feed";
        $selection=array_map(fn($id)=>['member_id'=>$id,'selection'=>'starting'],array_slice($this->members[$sq],0,5));
        $selection[]=['member_id'=>$this->members[$sq][5],'selection'=>'substitute'];
        $this->sign($this->coach);
        $this->put($line,['revision'=>0,'submit_lineup'=>true,'selection'=>$selection])->assertSessionHasNoErrors();
        $this->post($release,['publish'=>true])->assertForbidden();
        $this->getJson($feed)->assertOk()->assertJsonPath('lineups.state','before_kickoff')->assertJsonCount(0,'lineups.teams');
        $this->sign($this->committee);
        $this->post($release,['publish'=>true])->assertSessionHasErrors('general');
        $this->assertNull(DB::table('fixtures')->where('id',$f->id)->value('lineups_published_at'));
        // Publication consent is independent of internal eligibility.
        $privateMember=$this->members[$sq][0];
        DB::table('roster_members')->where('id',$privateMember)->update(['public_publishable'=>false]);
        $privateName=DB::table('roster_members')->where('id',$privateMember)->value('display_name_snapshot');
        $this->travel(2)->days();
        $this->getJson($feed)->assertJsonPath('lineups.state','hidden')->assertJsonCount(0,'lineups.teams');
        $this->get("/committee/competitions/{$this->competition}/fixtures/{$f->id}")->assertInertia(fn(Assert $p)=>$p->where('publicLineups.can_publish',true)->where('publicLineups.published',false));
        $this->post($release,['publish'=>true])->assertSessionHasNoErrors();
        $public=$this->getJson($feed)->assertOk()->assertJsonPath('lineups.state','published')->assertJsonCount(2,'lineups.teams')->assertJsonMissing(['name'=>$privateName]);
        $available=collect($public->json('lineups.teams'))->firstWhere('status','published');
        $this->assertCount(5,$available['players']);
        $this->assertArrayNotHasKey('member_id',$available['players'][0]);$this->assertArrayNotHasKey('player_id',$available['players'][0]);
        $this->assertDatabaseHas('audit_events',['action_key'=>'lineup.public_published','entity_id'=>$f->id,'actor_id'=>$this->committee->id]);
        $this->post($release,['publish'=>true])->assertSessionHasNoErrors();
        $this->assertSame(1,DB::table('audit_events')->where('action_key','lineup.public_published')->count());
        $this->post($release,['publish'=>false])->assertSessionHasNoErrors();
        $this->getJson($feed)->assertJsonPath('lineups.state','hidden')->assertJsonCount(0,'lineups.teams');
        $this->post($release,['publish'=>true])->assertSessionHasNoErrors();
        DB::table('seasons')->where('id',$this->season)->update(['status'=>'archived']);
        $this->post($release,['publish'=>false])->assertSessionHasErrors('general');
        $this->getJson($feed)->assertJsonPath('lineups.state','published');
        DB::table('fixtures')->where('id',$f->id)->update(['superseded_at'=>now()]);
        $this->getJson($feed)->assertNotFound();
        $this->travelBack();
    }

    public function test_public_teams_show_only_published_rosters_and_official_player_statistics(): void
    {
        $this->setupCompetition('league',2);
        $this->get('/teams')->assertInertia(fn(Assert $p)=>$p->component('PublicTeamHub')->has('payload.teams',0));
        DB::table('roster_versions')->whereIn('squad_id',$this->squads)->update(['published_at'=>now()]);
        $f=$this->publishFixture();
        $sq=(int)$f->home_squad_id;
        $st=(int)DB::table('squads')->where('id',$sq)->value('season_team_id');
        $teamUrl='/teams/'.$st;
        $private=$this->members[$sq][7];
        $privateProfile=DB::table('roster_members')->where('id',$private)->value('player_id');
        DB::table('player_profiles')->where('id',$privateProfile)->update(['publication_allowed'=>false]);
        $this->get('/teams')->assertInertia(fn(Assert $p)=>$p->component('PublicTeamHub')->has('payload.teams',2));
        $this->get($teamUrl)->assertInertia(fn(Assert $p)=>$p->where('payload.team.players',7)->has('payload.players',7)->where('payload.team.gf',0)->missing('payload.players.0.player_id')->missing('payload.players.0.username'));
        $this->travel(2)->days();
        $this->post($this->resultUrl($f).'/direct',['revision'=>$f->revision,'confirmed'=>true])->assertSessionHasNoErrors();
        $f=DB::table('fixtures')->find($f->id);
        $this->post($this->resultUrl($f).'/finalize',$this->reportPayload($f,2,1))->assertSessionHasNoErrors();
        $this->get($teamUrl)->assertInertia(fn(Assert $p)=>$p->where('payload.team.p',1)->where('payload.team.w',1)->where('payload.team.gf',2)->where('payload.players.0.apps',1)->where('payload.players.0.goals',2)->has('payload.matches',1));
        $this->get('/matches/'.$f->id)->assertInertia(fn(Assert $p)=>$p->component('PublicTeamHub')->where('payload.match.score',[2,1])->where('payload.lineups.state','hidden'));
        $this->get('/teams/999999')->assertNotFound();
        $this->travelBack();
    }


    public function test_team_first_roster_publication_enables_committee_lineup_release(): void
    {
        $this->setupCompetition('league', 2);
        $f = $this->publishFixture();
        $sq = $this->squads[0];
        $team = DB::table('squads')->where('id', $sq)->value('season_team_id');
        $version = DB::table('squads')->where('id', $sq)->value('current_roster_version_id');
        DB::table('squads')->whereIn('id', $this->squads)->update(['published_roster_version_id' => null]);
        DB::table('roster_versions')->whereIn('squad_id', $this->squads)->update(['published_at' => null]);
        $selection = array_map(fn ($id) => ['member_id' => $id, 'selection' => 'starting'], array_slice($this->members[$sq], 0, 5));
        $this->sign($this->coach);
        $this->put("/my/matches/$f->id/lineups/$sq", ['revision' => 0, 'submit_lineup' => true, 'selection' => $selection])->assertSessionHasNoErrors();
        $this->post("/committee/rosters/$sq/publish", ['version_id' => $version])->assertForbidden();
        $this->sign($this->committee);
        $this->travel(2)->days();
        $url = "/committee/competitions/{$this->competition}/fixtures/{$f->id}";
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('publicLineups.can_publish', false));
        $this->get("/committee/teams/$team")->assertOk();
        $this->from("/committee/teams/$team")->post("/committee/rosters/$sq/publish", ['version_id' => $version])->assertRedirect("/committee/teams/$team")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('squads', ['id' => $sq, 'published_roster_version_id' => $version]);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('publicLineups.can_publish', true));
        $this->post($url.'/public-lineups', ['publish' => true])->assertSessionHasNoErrors();
        $this->getJson("/matches/$f->id/feed")->assertJsonPath('lineups.state', 'published');
        $this->travelBack();
    }


}
