<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CompetitionDraw;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompetitionWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $committee;

    private int $season;

    private function setupWorkspace(): void
    {
        $this->committee = User::factory()->create(['role' => 'committee']);
        $this->actingAs($this->committee)->withSession(['auth_version' => $this->committee->auth_version]);
        $this->season = DB::table('seasons')->insertGetId(['name' => 'Academic year', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString(), 'status' => 'registration']);
    }

    private function competition(string $name): int
    {
        return DB::table('competitions')->insertGetId(['season_id' => $this->season, 'name' => $name, 'status' => 'registration', 'registration_deadline' => now()->addDay(), 'min_roster' => 5, 'max_roster' => 8, 'players_per_side' => 5, 'substitutes_limit' => 3]);
    }

    private function squad(int $competition, int $n, bool $approved = true): int
    {
        $name = "Team $competition-$n";
        $team = DB::table('teams')->insertGetId(['name' => $name, 'type' => 'internal']);
        $st = DB::table('season_teams')->insertGetId(['season_id' => $this->season, 'team_id' => $team, 'display_name_snapshot' => $name, 'class_label' => 'Year '.$n, 'status' => 'active']);
        $sq = DB::table('squads')->insertGetId(['season_team_id' => $st, 'competition_id' => $competition, 'scope_key' => "internal:$competition:$st", 'context' => 'internal', 'status' => 'registered']);
        if ($approved) {
            $v = DB::table('roster_versions')->insertGetId(['squad_id' => $sq, 'version_no' => 1, 'status' => 'approved']);
            DB::table('squads')->where('id', $sq)->update(['current_roster_version_id' => $v]);
        }

        return $sq;
    }

    private function league(int $competition): void
    {
        $d = app(CompetitionDraw::class);
        $d->publish($competition, $this->committee, ['format' => 'league', 'entrant_ids' => array_column($d->entrants($competition), 'id'), 'rounds' => 1, 'duration' => 40, 'points' => ['win' => 3, 'draw' => 1, 'loss' => 0], 'tiebreak' => ['gd', 'gs'], 'final_resolution' => 'playoff', 'knockout_tie' => 'penalties']);
    }

    public function test_overview_and_entries_keep_selected_competition_and_paginate(): void
    {
        $this->setupWorkspace();
        $a = $this->competition('Futsal');
        $b = $this->competition('Monsoon');
        for ($i = 1; $i <= 11; $i++) {
            $this->squad($a, $i, false);
        }
        $foreign = $this->squad($b, 1, false);
        $this->get("/committee/competitions/$b")->assertInertia(fn (Assert $p) => $p->component('workspace/StageTwo')->where('competitionWorkspace.id', $b)->where('competitionWorkspace.tab', 'overview')->where('competitionWorkspace.registered', 1)->where('competitionWorkspace.approved', 0)->where('competitionWorkspace.rules_available', false)->where('competitionWorkspace.next', 'teams'));
        $this->get("/committee/competitions/$a/entries")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('competitionWorkspace.tab', 'teams')->where('data.entryCounts.total', 11)->has('data.entryRows.data', 10)->where('data.entryRows.total', 11));
        $this->get("/committee/competitions/$a/entries?page=2")->assertInertia(fn (Assert $p) => $p->has('data.entryRows.data', 1)->where('data.entryRows.current_page', 2));
        $this->get("/committee/competitions/$a/entries?q=Team%20$b-1")->assertInertia(fn (Assert $p) => $p->has('data.entryRows.data', 0));
        $this->get("/committee/competitions/$a/rosters/$foreign")->assertNotFound();
        $this->get("/committee/competitions/$a/rosters/$foreign/accounts")->assertNotFound();
        $this->post("/committee/competitions/$a/rosters/$foreign/decision", ['decision' => 'approve', 'version_id' => 1])->assertNotFound();
    }

    public function test_draw_fixture_and_legacy_links_preserve_competition_and_permissions(): void
    {
        $this->setupWorkspace();
        $a = $this->competition('Futsal');
        $b = $this->competition('Monsoon');
        $sa = $this->squad($a, 1);
        $this->squad($a, 2);
        $sb = $this->squad($b, 1);
        $this->squad($b, 2);
        $this->league($a);
        $this->league($b);
        $fa = (int) DB::table('fixtures')->where('competition_id', $a)->value('id');
        $fb = (int) DB::table('fixtures')->where('competition_id', $b)->value('id');
        $this->get("/committee/competitions/$a")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.fixtures', 1)->where('competitionWorkspace.next', 'fixtures')->where('competitionWorkspace.fixtures_available', true)->where('competitionWorkspace.duration', 40));
        $this->get("/committee/competitions/$a/builder")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('competitionWorkspace.tab', 'rules'));
        $this->get("/committee/competitions/$a/fixtures")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('competitionWorkspace.tab', 'fixtures')->has('rows.data', 1)->where('rows.data.0.id', $fa)->where('rows.data.0.lineup_count', null));
        $this->get("/committee/fixtures?competition=$a")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('rows.data.0.id', $fa));
        $this->get('/committee/fixtures')->assertRedirect('/committee/competitions');
        $this->get("/committee/fixtures/$fa")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('competitionWorkspace.tab', 'fixtures'));
        $this->get("/committee/competitions/$a/fixtures/$fb")->assertNotFound();
        $this->put("/committee/competitions/$a/fixtures/$fb", ['kickoff' => now()->addDay()->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'venue' => 'University ground', 'revision' => 0])->assertNotFound();
        $this->get("/committee/competitions/$a/rosters/$sb")->assertNotFound();
        $this->get("/committee/competitions/$a/rosters/$sa")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('competitionWorkspace.tab', 'teams'));
        $this->get("/committee/competitions/$a/rosters/$sa/accounts?squad=$sb")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.id', $a)->where('data.squad.id', $sa));
        $this->get("/committee/competitions/$a/fixtures/$fa/edit")->assertInertia(fn (Assert $p) => $p->where('editing', true)->where('competitionWorkspace.id', $a));
        $this->put("/committee/competitions/$a/fixtures/$fa", ['kickoff' => now()->addDay()->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'venue' => 'University ground', 'revision' => 0])->assertSessionHasNoErrors()->assertRedirect("/committee/competitions/$a/fixtures/$fa");
        $this->assertNull(DB::table('fixtures')->where('id', $fb)->value('kickoff_at'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->withSession(['auth_version' => $admin->auth_version])->get("/committee/competitions/$a/entries")->assertForbidden();
    }

    public function test_fresh_and_archived_workspace_have_truthful_progress(): void
    {
        $this->setupWorkspace();
        $fresh = $this->competition('Fresh competition');
        $this->get("/committee/competitions/$fresh")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.registered', 0)->where('competitionWorkspace.approved', 0)->where('competitionWorkspace.fixtures', 0)->where('competitionWorkspace.registration_open', true)->where('competitionWorkspace.rules_available', false)->where('competitionWorkspace.fixtures_available', false)->where('competitionWorkspace.next', 'teams'));
        $this->get("/committee/competitions/$fresh/entries")->assertInertia(fn (Assert $p) => $p->where('data.entryCounts.total', 0)->has('data.entryRows.data', 0));
        $a = $this->competition('Archived competition');
        $this->squad($a, 1);
        $this->squad($a, 2);
        $this->league($a);
        DB::table('seasons')->where('id', $this->season)->update(['status' => 'archived']);
        $this->get("/committee/competitions/$a")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.archived', true)->where('competitionWorkspace.registration_open', false)->where('competitionWorkspace.approved', 2)->where('competitionWorkspace.next', 'overview')->where('competitionWorkspace.fixtures_available', true));
        $this->get("/committee/competitions/$a/fixtures")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.archived', true)->where('rows.data.0.editable', false));
    }

    public function test_workflow_next_action_kickoff_bounds_and_scoped_return(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-07 15:29:00', 'Asia/Yangon'));
        $this->setupWorkspace();
        $a = $this->competition('Futsal');
        $b = $this->competition('Other');
        $sa = $this->squad($a, 1); $sb = $this->squad($a, 2);
        $this->squad($b, 1); $this->squad($b, 2);
        $this->league($a); $this->league($b);
        $f = DB::table('fixtures')->where('competition_id', $a)->first();
        $foreign = DB::table('fixtures')->where('competition_id', $b)->first();
        $fixture = "/committee/competitions/$a/fixtures/$f->id";
        $result = "/committee/competitions/$a/results/$f->id";
        $ends = DB::table('seasons')->where('id', $this->season)->value('ends_on');
        $this->get($fixture.'/edit?search=Team&status=unscheduled&page=2')->assertInertia(fn (Assert $p) => $p->where('scheduleBounds.min', '2027-01-07T15:30')->where('scheduleBounds.max', $ends.'T23:19')->where('scheduleBounds.available', true)->where('competitionWorkspace.next_action', 'schedule'));
        $this->put($fixture, ['kickoff'=>'2027-01-07T15:29','venue'=>'QA Ground','revision'=>0])->assertSessionHasErrors('kickoff');
        $this->put($fixture, ['kickoff'=>$ends.'T23:20','venue'=>'QA Ground','revision'=>0])->assertSessionHasErrors('kickoff');
        $this->put($fixture.'?search=Team&status=unscheduled&page=2', ['kickoff'=>'2027-01-07T15:30','venue'=>'QA Ground','revision'=>0])->assertSessionHasNoErrors()->assertRedirect($fixture.'?search=Team&status=unscheduled&page=2');
        $rev=(int) DB::table('fixtures')->where('id',$f->id)->value('revision');
        $this->post("/committee/competitions/$a/fixtures/publish?search=Team&status=published", ['expected'=>[['id'=>$f->id,'revision'=>$rev]]])->assertSessionHasNoErrors()->assertRedirect("/committee/competitions/$a/fixtures?search=Team&status=published");
        $this->get("/committee/competitions/$a")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.next','results')->where('competitionWorkspace.next_action','workflow_waiting')->where('competitionWorkspace.next_fixture_id',$f->id)->where('competitionWorkspace.lineup_slots',2)->where('competitionWorkspace.lineups_submitted',0));
        $this->get($result)->assertInertia(fn (Assert $p) => $p->where('fixture.workflow_state','workflow_waiting')->where('fixture.can_start',false)->where('fixture.home_lineup_submitted',false)->where('fixture.away_lineup_submitted',false));
        $this->get("/committee/competitions/$a/results/$foreign->id")->assertNotFound();
        $rev=(int) DB::table('fixtures')->where('id',$f->id)->value('revision');
        $this->post($result.'/start',['revision'=>$rev,'confirmed'=>true])->assertSessionHasErrors('general');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-07 15:30:00', 'Asia/Yangon'));
        $this->get($result)->assertInertia(fn (Assert $p) => $p->where('fixture.workflow_state','workflow_start')->where('fixture.can_start',true));
        $this->post($result.'/start?status=scheduled', ['revision'=>$rev,'confirmed'=>true])->assertSessionHasNoErrors()->assertRedirect($result.'?status=scheduled');
        $this->get("/committee/competitions/$a")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.next_action','workflow_live'));
        $rev=(int) DB::table('fixtures')->where('id',$f->id)->value('revision');
        $this->post($result.'/end',['revision'=>$rev,'confirmed'=>true,'home'=>0,'away'=>0])->assertSessionHasNoErrors();
        $this->get("/committee/competitions/$a")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.next_action','workflow_report'));
        $this->get("/committee/competitions/$b")->assertInertia(fn (Assert $p) => $p->where('competitionWorkspace.next_action','schedule'));
        $this->travelBack();
    }

    public function test_five_team_fixture_and_result_lists_use_bounded_queries(): void
    {
        $this->setupWorkspace();
        $id = $this->competition('Five team league');
        for ($i = 1; $i <= 5; $i++) {
            $this->squad($id, $i);
        }
        $this->league($id);
        foreach (['fixtures', 'results'] as $tab) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $response = $this->get("/committee/competitions/$id/$tab");
                $queries = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
            $response->assertInertia(fn (Assert $p) => $p->has('rows.data', 10)->where('counts.total', 10)->where('competitionWorkspace.id', $id));
            $this->assertLessThanOrEqual(42, $queries, "Read-only $tab projection should not query each fixture separately.");
        }

        $fixtures = DB::table('fixtures')->where('competition_id', $id)->orderBy('source_index')->get();
        $service = app(\App\Services\MatchSchedule::class);
        $batch = $service->fixtureViews($fixtures);
        foreach ($fixtures as $fixture) {
            $this->assertSame($service->fixtureView($fixture), $batch[$fixture->id]);
        }
    }

}
