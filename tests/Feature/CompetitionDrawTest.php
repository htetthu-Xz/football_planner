<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CompetitionDraw;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompetitionDrawTest extends TestCase
{
    use RefreshDatabase;

    private User $committee;

    private int $season;

    private int $competition;

    private array $ids;

    private function setupTeams(int $count): void
    {
        $this->committee = User::factory()->create(['role' => 'committee']);
        $this->actingAs($this->committee)->withSession(['auth_version' => $this->committee->auth_version]);
        $this->season = DB::table('seasons')->insertGetId(['name' => 'Academic year', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString(), 'status' => 'registration']);
        $this->competition = DB::table('competitions')->insertGetId(['season_id' => $this->season, 'name' => 'Futsal Cup', 'status' => 'registration', 'registration_deadline' => now()->addDays(5), 'min_roster' => 5, 'max_roster' => 8, 'players_per_side' => 5, 'substitutes_limit' => 3]);
        $this->ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $team = DB::table('teams')->insertGetId(['name' => 'Class '.$i, 'type' => 'internal']);
            $st = DB::table('season_teams')->insertGetId(['season_id' => $this->season, 'team_id' => $team, 'display_name_snapshot' => 'Class '.$i, 'class_label' => 'Year '.$i, 'status' => 'active']);
            $sq = DB::table('squads')->insertGetId(['season_team_id' => $st, 'competition_id' => $this->competition, 'scope_key' => 'internal:'.$this->competition.':'.$st, 'context' => 'internal', 'status' => 'registered']);
            $v = DB::table('roster_versions')->insertGetId(['squad_id' => $sq, 'version_no' => 1, 'status' => 'approved', 'decided_by' => $this->committee->id, 'decided_at' => now()]);
            DB::table('squads')->where('id', $sq)->update(['current_roster_version_id' => $v]);
            $this->ids[] = $sq;
        }
    }

    private function url(): string
    {
        return '/committee/competitions/'.$this->competition.'/builder';
    }

    private function payload(string $format = 'group', array $groups = [2, 2]): array
    {
        return ['format' => $format, 'groups' => $groups, 'entrant_ids' => array_column(app(CompetitionDraw::class)->entrants($this->competition), 'id'), 'rounds' => 1,
            'matches' => [['name' => 'Final', 'home' => 'g:0:1', 'away' => 'g:1:1'], ['name' => 'Third place', 'home' => 'g:0:2', 'away' => 'g:1:2']],
            'duration' => 40, 'points' => ['win' => 3, 'draw' => 1, 'loss' => 0], 'tiebreak' => ['gd', 'gs'], 'final_resolution' => 'playoff', 'knockout_tie' => 'penalties', 'third_place' => false];
    }

    private function rule(): int
    {
        return (int) DB::table('competitions')->where('id', $this->competition)->value('current_rule_version_id');
    }

    private function draw(): array
    {
        return json_decode(DB::table('competition_draw_versions')->where('competition_id', $this->competition)->orderByDesc('id')->value('allocation'), true);
    }

    public function test_four_and_five_teams_commit_once_and_public_projection(): void
    {
        $this->setupTeams(5);
        $this->get('/competitions/'.$this->competition.'/draw')->assertNotFound();
        $this->post($this->url().'/publish', $this->payload('group', [3, 2]))->assertSessionHasNoErrors()->assertRedirect($this->url());
        $this->assertDatabaseCount('competition_draw_versions', 0);
        $this->get('/competitions/'.$this->competition.'/draw')->assertInertia(fn (Assert $p) => $p->component('PublicDraw')->has('versions.0.entrants', 5)->missing('versions.0.entrants.0.roster_id')->has('draws', 0));
        $rule = $this->rule();
        $this->post($this->url().'/draw', ['rule_id' => $rule])->assertSessionHasNoErrors();
        $groups = $this->draw()['groups'];
        $this->assertEquals([3, 2], array_map('count', $groups));
        $this->assertEqualsCanonicalizing($this->ids, array_merge(...$groups));
        $fixtures = json_decode(DB::table('competition_draw_versions')->value('fixtures'), true);
        $this->assertCount(6, $fixtures);
        $this->post($this->url().'/draw', ['rule_id' => $rule])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('competition_draw_versions', 1);
        $this->post($this->url().'/publish', $this->payload('group', [3, 2]))->assertSessionHasErrors('general');
        $this->assertEquals($groups, $this->draw()['groups']);
    }

    public function test_invalid_capacity_paths_and_stale_entrants_never_publish(): void
    {
        $this->setupTeams(4);
        $this->post($this->url().'/publish', $this->payload('group', [3, 2]))->assertSessionHasErrors('groups');
        $p = $this->payload();
        $p['matches'][1]['home'] = 'g:0:1';
        $this->post($this->url().'/publish', $p)->assertSessionHasErrors('matches');
        $p = $this->payload();
        $p['matches'][0]['home'] = 'w:0';
        $this->post($this->url().'/publish', $p)->assertSessionHasErrors('matches');
        $p = $this->payload();
        $p['entrant_ids'] = array_slice($this->ids, 0, 3);
        $this->post($this->url().'/publish', $p)->assertSessionHasErrors('entrants');
        $p = $this->payload();
        $p['points']['win'] = 1;
        $this->post($this->url().'/publish', $p)->assertSessionHasErrors('points');
        $this->assertDatabaseCount('competition_rule_versions', 0);
        $this->post($this->url().'/publish', $this->payload())->assertSessionHasNoErrors();
        $this->post($this->url().'/draw', ['rule_id' => $this->rule()])->assertSessionHasNoErrors();
        $this->assertCount(4, json_decode(DB::table('competition_draw_versions')->value('fixtures'), true));
    }

    public function test_redraw_requires_reason_and_keeps_exact_old_result(): void
    {
        $this->setupTeams(4);
        $p = $this->payload();
        $this->post($this->url().'/publish', $p)->assertSessionHasNoErrors();
        $first = $this->rule();
        $this->post($this->url().'/draw', ['rule_id' => $first])->assertSessionHasNoErrors();
        $old = $this->draw();
        $oldId = DB::table('competitions')->value('current_draw_version_id');
        $p['expected_rule_id'] = $first;
        $this->post($this->url().'/publish', $p)->assertSessionHasErrors('reason');
        $p['reason'] = 'Committee corrected the capacity decision.';
        $this->post($this->url().'/publish', $p)->assertSessionHasNoErrors();
        $second = $this->rule();
        $this->assertNotEquals($first, $second);
        $this->assertEquals($oldId, DB::table('competitions')->value('current_draw_version_id'));
        $this->get('/competitions/'.$this->competition.'/draw')->assertInertia(fn (Assert $p) => $p->component('PublicDraw')->has('versions', 2)->has('draws', 1));
        $this->post($this->url().'/draw', ['rule_id' => $first])->assertSessionHasErrors('general');
        $this->post($this->url().'/draw', ['rule_id' => $second])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('competition_draw_versions', 2);
        $this->assertEquals($old, json_decode(DB::table('competition_draw_versions')->where('id', $oldId)->value('allocation'), true));
        DB::table('competitions')->where('id', $this->competition)->update(['status' => 'live']);
        $p['expected_rule_id'] = $second;
        $this->post($this->url().'/publish', $p)->assertSessionHasErrors('general');
        $this->assertDatabaseCount('competition_rule_versions', 2);
    }

    public function test_league_and_odd_knockout(): void
    {
        $this->setupTeams(4);
        $p = $this->payload('league');
        $p['rounds'] = 2;
        $this->post($this->url().'/publish', $p)->assertSessionHasNoErrors();
        $rules = json_decode(DB::table('competition_rule_versions')->value('rules'), true);
        $this->assertCount(12, $rules['fixtures']);
        $this->post($this->url().'/draw', ['rule_id' => $this->rule()])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('competition_draw_versions', 0);
        // Exercise many odd/even sizes with a genuine random allocation, no fake opponents.
        for ($n = 2; $n <= 33; $n++) {
            $entrants = array_map(fn ($i) => ['id' => $i, 'name' => 'Team '.$i], range(1, $n));
            $result = app(CompetitionDraw::class)->allocate(['format' => 'knockout', 'third_place' => $n >= 4], $entrants);
            $capacity = 2 ** ceil(log($n, 2));
            $this->assertCount((int) $capacity - $n, $result['allocation']['byes']);
            $this->assertCount($n - 1 + ($n >= 4 ? 1 : 0), $result['fixtures']);
            $slots = array_filter(array_merge(array_column($result['allocation']['slots'], 'home'), array_column($result['allocation']['slots'], 'away')));
            $this->assertEqualsCanonicalizing(range(1, $n), array_values($slots));
        }
    }

    public function test_eight_team_custom_paths_and_role_permissions(): void
    {
        $this->setupTeams(8);
        $p = $this->payload('group', [2, 2, 2, 2]);
        $p['matches'] = [['name' => 'SF1', 'home' => 'g:0:1', 'away' => 'g:1:1'], ['name' => 'SF2', 'home' => 'g:2:1', 'away' => 'g:3:1'], ['name' => 'Final', 'home' => 'w:0', 'away' => 'w:1'], ['name' => 'Third', 'home' => 'l:0', 'away' => 'l:1']];
        $this->post($this->url().'/publish', $p)->assertSessionHasNoErrors();
        $rule = $this->rule();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->withSession(['auth_version' => $admin->auth_version])->post($this->url().'/draw', ['rule_id' => $rule])->assertForbidden();
        $this->actingAs($this->committee)->withSession(['auth_version' => $this->committee->auth_version])->post($this->url().'/draw', ['rule_id' => $rule])->assertSessionHasNoErrors();
        $this->assertCount(8,json_decode(DB::table('competition_draw_versions')->value('fixtures'),true));
        $this->assertEqualsCanonicalizing($this->ids,array_merge(...$this->draw()['groups']));
    }
}
