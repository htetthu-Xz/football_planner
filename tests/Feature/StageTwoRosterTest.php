<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FootballRoster;
use App\Services\Username;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StageTwoRosterTest extends TestCase
{
    use RefreshDatabase;

    private User $committee;

    private int $season;

    private int $competition;

    private int $team;

    private int $squad;

    private User $captain;

    private function as(User $u): static
    {
        return $this->actingAs($u)->withSession(['auth_version' => $u->auth_version]);
    }

    private function seasonData(): array
    {
        return ['name' => 'Test season', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()];
    }

    private function rules(): array
    {
        return ['season_id' => $this->season, 'name' => 'Test Cup', 'registration_deadline' => now('Asia/Yangon')->addDays(5)->format('Y-m-d\TH:i'), 'players_per_side' => 2, 'substitutes_limit' => 2];
    }

    private function setupFlow(): void
    {
        $this->committee = User::factory()->create(['role' => 'committee']);
        $this->as($this->committee)->post('/committee/seasons', $this->seasonData())->assertSessionHasNoErrors()->assertRedirect();
        $this->season = (int) DB::table('seasons')->value('id');
        $this->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Year One', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $this->team = (int) DB::table('season_teams')->value('id');
        $this->post('/committee/competitions', $this->rules())->assertSessionHasNoErrors();
        $this->competition = (int) DB::table('competitions')->value('id');
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasErrors('season_team_id');
        $this->captain = $this->legacyCaptain($this->team, 'S001', 'captain@example.invalid', 'Test Captain');
        $this->squad = (int) DB::table('squads')->where('season_team_id', $this->team)->whereNull('competition_id')->value('id');
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $this->latest()->id, 'player_id' => DB::table('player_profiles')->where('user_id', $this->captain->id)->value('id'), 'jersey_number' => 0]);
        $this->assertTrue($this->captain->must_change_password);
        $this->assertSame('player', $this->captain->role);
        $this->as($this->captain)->get('/my/rosters/'.$this->squad)->assertRedirect('/password/initial');
        $this->put('/password/initial', ['current_password' => 'TempPass123', 'password' => 'ChangedPass123', 'password_confirmation' => 'ChangedPass123'])->assertSessionHasNoErrors();
        $this->captain->refresh();
    }

    private function legacyCaptain(int $team, string $studentKey, string $email, string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'role' => 'player', 'season_id' => $this->season, 'email' => $email, 'password' => 'TempPass123', 'must_change_password' => true]);
        DB::table('player_profiles')->insert(['user_id' => $user->id, 'season_id' => $this->season, 'student_key' => $studentKey, 'school_email' => $email, 'full_name' => $name, 'class_label' => 'Year 1', 'public_display_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/committee/teams/'.$team.'/captain', ['mode' => 'existing', 'player_id' => $user->id])->assertSessionHasNoErrors()->assertSessionHas('credential_issued', false);

        return $user;
    }

    public function test_new_season_captain_and_explicit_existing_selection(): void
    {
        $this->setupFlow();
        $this->as($this->committee)->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Reserve Year One', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $team = (int) DB::table('season_teams')->where('display_name_snapshot', 'Reserve Year One')->value('id');
        $this->post('/committee/teams/'.$team.'/captain', ['mode' => 'new', 'full_name' => 'New Captain', 'password' => 'TempPass123'])->assertSessionHasNoErrors()->assertSessionHas('credential_issued', true);
        $created = User::where('name', 'New Captain')->firstOrFail();
        $this->assertSame('newcaptain', $created->username);
        $this->assertNull($created->email);
        $this->assertSame($this->season, $created->season_id);
        $this->assertTrue($created->must_change_password);
        $this->assertDatabaseHas('player_profiles', ['user_id' => $created->id, 'student_key' => null, 'school_email' => null, 'class_label' => 'Year 1']);
        $hash = $created->password;
        $this->post('/committee/teams/'.$team.'/captain', ['mode' => 'existing', 'player_id' => $this->captain->id])->assertSessionHasErrors('player_id');
        $this->post('/committee/teams/'.$team.'/revoke', ['kind' => 'captain'])->assertSessionHasNoErrors();
        $this->post('/committee/teams/'.$team.'/captain', ['mode' => 'existing', 'player_id' => $created->id])->assertSessionHasNoErrors()->assertSessionHas('credential_issued', false);
        $this->assertEquals($hash, $created->fresh()->password);
        $this->assertDatabaseCount('player_profiles', 2);
        $otherSeason = DB::table('seasons')->insertGetId(['name' => 'Other year', 'starts_on' => now()->addYear()->toDateString(), 'ends_on' => now()->addYears(2)->toDateString(), 'status' => 'registration']);
        $foreign = User::factory()->create(['role' => 'player', 'season_id' => $otherSeason]);
        $this->post('/committee/teams/'.$team.'/captain', ['mode' => 'existing', 'player_id' => $foreign->id])->assertSessionHasErrors('player_id');
        $this->post('/committee/teams/'.$team.'/captain', ['mode' => 'new', 'full_name' => 'Rejected', 'password' => 'TempPass123', 'student_key' => 'DO-NOT-STORE'])->assertSessionHasErrors('student_key');
        $this->get('/committee/teams/'.$team)->assertInertia(fn (Assert $p) => $p->where('data.team.captain.id', $created->id)->where('data.players.0.id', $created->id)->missing('data.existing_teams'));
        $this->post('/committee/teams/'.$team.'/register', ['competition_id' => $this->competition])->assertSessionHasErrors('season_team_id');
        $this->get('/committee/teams/'.$team)->assertInertia(fn (Assert $p) => $p->has('data.team.entries', 0)->where('data.team.team_roster.member_count', 1));
    }

    public function test_player_usernames_use_names_and_only_append_digits_on_collision(): void
    {
        $this->setupFlow();
        $this->as($this->committee)->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Username A', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $firstTeam = (int) DB::table('season_teams')->where('display_name_snapshot', 'Username A')->value('id');
        $this->post('/committee/teams/'.$firstTeam.'/captain', ['mode' => 'new', 'full_name' => 'Khant Si Thu', 'password' => 'TempPass123'])->assertSessionHasNoErrors()->assertSessionHas('credential_username', 'khantsithu');
        $first = User::where('username', 'khantsithu')->firstOrFail();
        $this->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Username B', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $secondTeam = (int) DB::table('season_teams')->where('display_name_snapshot', 'Username B')->value('id');
        $this->post('/committee/teams/'.$secondTeam.'/captain', ['mode' => 'new', 'full_name' => 'Khant Si Thu', 'password' => 'TempPass123'])->assertSessionHasNoErrors();
        $second = User::where('name', 'Khant Si Thu')->where('id', '!=', $first->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^khantsithu[0-9]{2}$/', $second->username);
        $this->assertSame('khantsithu', $first->fresh()->username);
        $this->assertMatchesRegularExpression('/^bo[0-9]{2}$/', Username::forPlayer('Bo'));
        $this->assertSame('khnatsithu', Username::forPlayer('ခန့်စည်သူ'));
        $this->assertSame('testplayer', Username::forPlayer('Test Player'));
    }

    private function members(): array
    {
        return [
            ['player_id' => DB::table('player_profiles')->where('user_id', $this->captain->id)->value('id'), 'full_name' => 'Test Captain', 'jersey_number' => 1, 'position' => 'goalkeeper'],
            ['player_id' => DB::table('player_profiles')->where('season_id', $this->season)->where('full_name', 'Test Player')->value('id'), 'full_name' => 'Test Player', 'jersey_number' => 2, 'position' => 'defender'],
        ];
    }

    private function submit(array $members, ?int $version = null, ?int $revision = null, bool $submit = true): void
    {
        // The browser sends the explicit profile ID returned after each saved draft.
        foreach ($members as &$member) {
            if (! $member['player_id']) {
                $member['player_id'] = DB::table('roster_members as m')->join('roster_versions as v', 'v.id', '=', 'm.roster_version_id')->where('v.squad_id', $this->squad)->where('m.display_name_snapshot', $member['full_name'])->value('m.player_id');
            }
        }
        unset($member);
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $version ?? $this->latest()->id, 'revision' => $revision ?? $this->latest()->revision, 'submit' => $submit, 'members' => $members])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function startRevision(object $version): object
    {
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $version->id, 'revision' => $version->revision, 'submit' => false, 'start_revision' => true, 'members' => []])->assertSessionHasNoErrors()->assertRedirect();

        return $this->latest();
    }

    private function latest(): object
    {
        return DB::table('roster_versions')->where('squad_id', $this->squad)->orderByDesc('version_no')->firstOrFail();
    }

    private function approve(int $id): void
    {
        $this->as($this->committee)->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $id, 'decision' => 'approve'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_season_team_registration_validation_and_role_boundaries(): void
    {
        $this->setupFlow();
        $this->as($this->committee)->post('/committee/seasons', [...$this->seasonData(), 'ends_on' => now()->subDays(8)->toDateString()])->assertSessionHasErrors(['name', 'ends_on']);
        $this->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Year One', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasErrors('name');
        $this->post('/committee/competitions', [...$this->rules(), 'name' => 'Invalid', 'max_roster' => 1])->assertSessionHasErrors('max_roster');
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasErrors('season_team_id');
        $this->assertDatabaseCount('squads', 1);
        foreach (['admin', 'coach', 'player'] as $role) {
            $user = User::factory()->create(['role' => $role, 'season_id' => in_array($role, ['coach', 'player'], true) ? $this->season : null]);
            $this->as($user)->get('/committee/seasons')->assertForbidden();
            $this->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => 1, 'decision' => 'approve'])->assertForbidden();
            $this->get('/my/rosters/'.$this->squad)->assertForbidden();
        }
        $this->as($this->committee)->get('/committee/teams/'.$this->team)->assertOk();
        $this->get('/committee/competitions/'.$this->competition)->assertOk();
    }

    public function test_team_roster_limits_are_enforced_before_competition_registration(): void
    {
        $this->setupFlow();
        $this->assertDatabaseHas('competitions', ['id' => $this->competition, 'min_roster' => 2, 'max_roster' => 99]);
        $edit = ['season_id' => $this->season, 'name' => 'Year One', 'class_label' => 'Year 1', 'min_roster' => 2, 'max_roster' => 3];
        $this->as($this->committee)->patch('/committee/teams/'.$this->team, [...$edit, 'min_roster' => 4])->assertSessionHasErrors('max_roster');
        $this->patch('/committee/teams/'.$this->team, $edit)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('season_teams', ['id' => $this->team, 'min_roster' => 2, 'max_roster' => 3]);
        $v = $this->latest();
        $one = array_slice($this->members(), 0, 1);
        $this->as($this->captain)->get('/my/rosters/'.$this->squad)->assertInertia(fn (Assert $p) => $p->where('data.squad.min_roster', 2)->where('data.squad.max_roster', 3));
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $v->id, 'revision' => $v->revision, 'submit' => true, 'members' => $one])->assertSessionHasErrors('members');
        $four = [...$this->members(), ['player_id' => null, 'full_name' => 'Extra One', 'jersey_number' => 3, 'position' => 'forward'], ['player_id' => null, 'full_name' => 'Extra Two', 'jersey_number' => 4, 'position' => 'midfielder']];
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $v->id, 'revision' => $v->revision, 'submit' => false, 'members' => $four])->assertSessionHasErrors('members');
        $this->submit($this->members());
        $this->approve((int) $this->latest()->id);
        $this->as($this->committee)->patch('/committee/teams/'.$this->team, [...$edit, 'min_roster' => 3])->assertSessionHasErrors('min_roster');
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $this->patch('/committee/teams/'.$this->team, [...$edit, 'max_roster' => 4])->assertSessionHasErrors('min_roster');
        $this->assertDatabaseHas('season_teams', ['id' => $this->team, 'min_roster' => 2, 'max_roster' => 3]);
        $this->assertDatabaseHas('roster_versions', ['id' => $this->latest()->id, 'status' => 'approved']);
    }

    public function test_submit_return_revision_approve_and_explicit_account_creation(): void
    {
        $this->setupFlow();
        $this->submit($this->members(), null, null, false);
        $draft = $this->latest();
        $this->assertSame('draft', $draft->status);
        $this->submit($this->members(), (int) $draft->id, (int) $draft->revision);
        $v = $this->latest();
        $this->assertSame('submitted', $v->status);
        $this->assertDatabaseCount('internal_eligibility_claims', 0);
        $this->assertNull(User::where('username', 'testplayer')->first());
        $this->as($this->committee)->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $v->id, 'decision' => 'return'])->assertSessionHasErrors('reason');
        $this->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $v->id, 'decision' => 'return', 'reason' => 'Correct player number'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $this->latest()->status);
        $returned = $this->latest();
        $revised = $this->startRevision($returned);
        $this->submit($this->members(), (int) $revised->id, (int) $revised->revision);
        $second = $this->latest();
        $this->assertSame(2, (int) $second->version_no);
        $this->approve((int) $second->id);
        $this->assertDatabaseCount('internal_eligibility_claims', 0);
        $player = DB::table('player_profiles')->where('full_name', 'Test Player')->firstOrFail();
        $this->assertNull($player->user_id);
        $captainHash = $this->captain->password;
        $response = $this->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $second->id])->assertCreated();
        $rows = collect($response->json('accounts'));
        $this->assertCount(2, $rows);
        $temp = $rows->firstWhere('name', 'Test Player')['password'];
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Za-hj-km-np-z2-9]{8}$/', $temp);
        $this->assertNull($rows->firstWhere('name', 'Test Captain')['password']);
        $account = User::where('username', 'testplayer')->firstOrFail();
        $hash = $account->password;
        $this->assertTrue($account->must_change_password);
        $this->assertTrue(Hash::check($temp, $hash));
        $this->assertSame($captainHash, $this->captain->fresh()->password);
        $this->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $second->id])->assertUnprocessable()->assertJsonValidationErrors('general');
        $this->assertSame($hash, $account->fresh()->password);
        $this->assertDatabaseCount('player_profiles', 2);
        $this->assertDatabaseHas('notifications', ['source_id' => $second->id, 'title_key' => 'stage2.roster_approved']);
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $entry = DB::table('squads')->where('competition_id', $this->competition)->firstOrFail();
        $this->assertDatabaseCount('internal_eligibility_claims', 2);
        $this->post('/committee/rosters/'.$entry->id.'/publish', ['version_id' => $entry->current_roster_version_id])->assertSessionHasNoErrors();
        $this->app['auth']->guard('web')->logout();
        $this->get('/teams/rosters/'.$entry->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicRoster')->has('players', 2)->where('players.0.name', 'Test Captain')->missing('players.0.student_key')->missing('players.0.school_email')->missing('players.0.player_id'));
    }

    public function test_saved_player_edits_and_explicit_revision_keep_approved_snapshot(): void
    {
        $this->setupFlow();
        $members = $this->members();
        $this->submit([$members[0]], null, null, false);
        $draft = $this->latest();
        $this->as($this->captain)->get('/my/rosters/'.$this->squad)->assertInertia(fn (Assert $p) => $p->has('data.members', 1)->missing('data.versions'));
        $this->submit($members, (int) $draft->id, (int) $draft->revision, false);
        $draft = $this->latest();
        $members[1]['jersey_number'] = 22;
        $this->submit($members, (int) $draft->id, (int) $draft->revision, false);
        $draft = $this->latest();
        $this->get('/my/rosters/'.$this->squad)->assertInertia(fn (Assert $p) => $p->where('data.members.1.jersey_number', 22));
        $this->submit($members, (int) $draft->id, (int) $draft->revision);
        $submitted = $this->latest();
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $submitted->id, 'revision' => $submitted->revision, 'submit' => false, 'members' => []])->assertSessionHasErrors('general');
        $this->approve((int) $submitted->id);
        $approved = $this->latest();
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $approved->id, 'revision' => $approved->revision, 'submit' => false, 'members' => []])->assertSessionHasErrors('general');
        $this->as(User::factory()->create(['role' => 'player', 'season_id' => $this->season]))->post('/my/rosters/'.$this->squad, ['version_id' => $approved->id, 'revision' => $approved->revision, 'submit' => false, 'start_revision' => true, 'members' => []])->assertForbidden();
        $revision = $this->startRevision($approved);
        $this->assertSame('draft', $revision->status);
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $revision->id, 'jersey_number' => 22]);
        $this->assertDatabaseHas('squads', ['id' => $this->squad, 'current_roster_version_id' => $approved->id]);
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $approved->id, 'revision' => $approved->revision, 'submit' => false, 'start_revision' => true, 'members' => []])->assertSessionHasErrors('general');
        $this->submit([$members[0]], (int) $revision->id, (int) $revision->revision, false);
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $approved->id, 'jersey_number' => 22]);
        $this->assertDatabaseMissing('roster_members', ['roster_version_id' => $revision->id, 'jersey_number' => 22]);
        $this->assertDatabaseCount('roster_versions', 2);
        $this->get('/my/rosters/'.$this->squad)->assertInertia(fn (Assert $p) => $p->has('data.members', 1)->missing('data.versions'));
        $latest = $this->latest();
        $this->submit($members, (int) $latest->id, (int) $latest->revision);
        $this->approve((int) $this->latest()->id);
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $latest = $this->latest();
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $latest->id, 'revision' => $latest->revision, 'submit' => false, 'start_revision' => true, 'members' => []])->assertSessionHasErrors('general');
    }

    public function test_invalid_member_and_duplicate_claims_are_atomic(): void
    {
        $this->setupFlow();
        $bad = $this->members();
        $bad[1]['jersey_number'] = 1;
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $this->latest()->id, 'revision' => $this->latest()->revision, 'submit' => true, 'members' => $bad])->assertSessionHasErrors('members.1.jersey_number');
        $bad = $this->members();
        $bad[1]['student_key'] = 'NO-LEGACY-ID';
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $this->latest()->id, 'revision' => $this->latest()->revision, 'submit' => true, 'members' => $bad])->assertSessionHasErrors('members.1.student_key');
        $bad = $this->members();
        $bad[1]['player_id'] = $bad[0]['player_id'];
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $this->latest()->id, 'revision' => $this->latest()->revision, 'submit' => true, 'members' => $bad])->assertSessionHasErrors('members.1.player_id');
        $this->assertDatabaseCount('roster_versions', 1);
        $this->submit($this->members());
        $v = $this->latest();
        $this->approve((int) $v->id);
        $this->as($this->committee)->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Year One B', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $team = (int) DB::table('season_teams')->where('display_name_snapshot', 'Year One B')->value('id');
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $team])->assertSessionHasErrors('season_team_id');
        $other = $this->legacyCaptain($team, 'S003', 'other@example.invalid', 'Other Captain');
        $other->update(['must_change_password' => false]);
        $squad = (int) DB::table('squads')->where('season_team_id', $team)->whereNull('competition_id')->value('id');
        $otherDraft = DB::table('roster_versions')->where('squad_id', $squad)->firstOrFail();
        $this->as($other)->get('/my/rosters/'.$this->squad)->assertForbidden();
        $this->post('/my/rosters/'.$squad, ['version_id' => $otherDraft->id, 'revision' => $otherDraft->revision, 'submit' => true, 'members' => $this->members()])->assertSessionHasErrors('members');
        $this->assertDatabaseCount('internal_eligibility_claims', 0);
    }

    public function test_stale_revision_deadline_and_revoke(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $v = $this->latest();
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => null, 'revision' => null, 'submit' => true, 'members' => $this->members()])->assertSessionHasErrors('general');
        DB::table('competitions')->where('id', $this->competition)->update(['registration_deadline' => now()->subSecond()]);
        $this->as($this->committee)->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $v->id, 'decision' => 'approve'])->assertSessionHasNoErrors();
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('internal_eligibility_claims', 0);
        $this->post('/committee/teams/'.$this->team.'/revoke', ['kind' => 'captain'])->assertSessionHasNoErrors();
        $this->as($this->captain)->get('/my/rosters/'.$this->squad)->assertForbidden();
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $v->id, 'revision' => $v->revision, 'submit' => true, 'members' => $this->members()])->assertForbidden();
    }

    public function test_return_revision_keeps_previous_approved_and_private_until_publish(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $first = $this->latest();
        $this->approve((int) $first->id);
        $this->get('/teams/rosters/'.$this->squad)->assertNotFound();
        $current = $this->startRevision($this->latest());
        $m = $this->members();
        $m[1]['jersey_number'] = 7;
        $this->submit($m, (int) $current->id, (int) $current->revision);
        $second = $this->latest();
        $this->as($this->committee)->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $second->id, 'decision' => 'return', 'reason' => 'Check number'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('squads', ['id' => $this->squad, 'current_roster_version_id' => $first->id, 'published_roster_version_id' => null]);
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $first->id, 'jersey_number' => 2]);
        $this->get('/teams/rosters/'.$this->squad)->assertNotFound();
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasErrors('season_team_id');
        $this->assertDatabaseCount('internal_eligibility_claims', 0);
    }

    public function test_identity_conflict_prevents_wrong_link_and_coach_only_scoped_view(): void
    {
        $this->setupFlow();
        $this->as($this->committee);
        $this->post('/committee/teams/'.$this->team.'/captain', ['student_key' => 'S001', 'school_email' => 'other-email@example.invalid', 'full_name' => 'Test Captain', 'class_label' => 'Year 1', 'password' => 'TempPass123'])->assertSessionHasErrors('student_key');
        $coach = User::factory()->create(['role' => 'coach', 'season_id' => $this->season]);
        $this->post('/committee/teams/'.$this->team.'/coach', ['coach_id' => $coach->id])->assertSessionHasNoErrors();
        $this->as($coach)->get('/my/teams')->assertOk()->assertInertia(fn (Assert $p) => $p->component('workspace/StageTwo')->where('data.team.id', $this->team));
        $this->get('/my/rosters/'.$this->squad)->assertForbidden();
        $this->as($this->committee)->post('/committee/teams/'.$this->team.'/coach', ['coach_id' => $this->captain->id])->assertSessionHasErrors('coach_id');
    }

    public function test_competing_submitted_rosters_approval_conflict_rolls_back_every_write(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $first = $this->latest();
        $this->as($this->committee)->post('/committee/teams', ['season_id' => $this->season, 'name' => 'Second squad', 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $team = (int) DB::table('season_teams')->where('display_name_snapshot', 'Second squad')->value('id');
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $team])->assertSessionHasErrors('season_team_id');
        $other = $this->legacyCaptain($team, 'S003', 'other@example.invalid', 'Another Captain');
        $other->update(['must_change_password' => false]);
        $squad = (int) DB::table('squads')->where('season_team_id', $team)->whereNull('competition_id')->value('id');
        $otherDraft = DB::table('roster_versions')->where('squad_id', $squad)->firstOrFail();
        $members = $this->members();
        $members[0] = ['player_id' => DB::table('player_profiles')->where('user_id', $other->id)->value('id'), 'full_name' => 'Another Captain', 'jersey_number' => 1, 'position' => 'goalkeeper'];
        array_splice($members, 1, 0, [['player_id' => null, 'full_name' => 'New Player', 'jersey_number' => 3, 'position' => 'forward']]);
        $this->as($other)->post('/my/rosters/'.$squad, ['version_id' => $otherDraft->id, 'revision' => $otherDraft->revision, 'submit' => true, 'members' => $members])->assertSessionHasErrors('members.2.player_id');
        $this->assertDatabaseMissing('player_profiles', ['full_name' => 'New Player']);
        $this->assertDatabaseHas('roster_versions', ['squad_id' => $squad, 'status' => 'draft']);
        $this->approve((int) $first->id);
        $this->assertDatabaseHas('squads', ['id' => $squad, 'current_roster_version_id' => null]);
        $this->assertDatabaseCount('internal_eligibility_claims', 0);
    }

    public function test_committee_player_reset_and_deactivation_revoke_sessions_without_replacing_identity(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $this->approve((int) $this->latest()->id);
        $p = DB::table('player_profiles')->where('full_name', 'Test Player')->firstOrFail();
        $issued = $this->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $this->latest()->id])->assertCreated()->json('accounts');
        $temp = collect($issued)->firstWhere('name', 'Test Player')['password'];
        $u = User::where('username', 'testplayer')->firstOrFail();
        $oldVersion = $u->auth_version;
        $this->post('/committee/players/'.$p->id.'/status', ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($u->fresh()->is_active);
        $this->assertGreaterThan($oldVersion, $u->fresh()->auth_version);
        $this->post('/committee/players/'.$p->id.'/status', ['is_active' => true])->assertSessionHasNoErrors();
        $this->post('/committee/players/'.$p->id.'/password', ['password' => $temp])->assertSessionHasErrors('password');
        $this->post('/committee/players/'.$p->id.'/password', ['password' => 'ResetPass123'])->assertSessionHasNoErrors()->assertSessionHas('credential_issued', true);
        $this->assertTrue(Hash::check('ResetPass123', $u->fresh()->password));
        $this->assertTrue($u->fresh()->must_change_password);
        $this->assertDatabaseHas('player_profiles', ['id' => $p->id, 'user_id' => $u->id]);
        $this->as(User::factory()->create(['role' => 'admin']))->post('/committee/players/'.$p->id.'/password', ['password' => 'Denied123'])->assertForbidden();
    }

    public function test_stable_team_identity_across_seasons_and_late_return(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $v = $this->latest();
        DB::table('competitions')->where('id', $this->competition)->update(['registration_deadline' => now()->subSecond()]);
        $this->as($this->committee)->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $v->id, 'decision' => 'return', 'reason' => 'Registration closed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roster_versions', ['id' => $v->id, 'status' => 'returned']);
        $team = DB::table('season_teams')->where('id', $this->team)->firstOrFail();
        $this->post('/committee/seasons', ['name' => 'Next season', 'starts_on' => now()->addMonths(2)->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString()])->assertSessionHasNoErrors();
        $next = (int) DB::table('seasons')->where('name', 'Next season')->value('id');
        $this->post('/committee/teams', ['season_id' => $next, 'name' => 'Year One', 'class_label' => 'Year 2', 'existing_team_id' => $team->team_id, 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasErrors('existing_team_id');
        $this->post('/committee/teams', ['season_id' => $next, 'name' => 'Year One', 'class_label' => 'Year 2', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('season_teams', ['season_id' => $next, 'display_name_snapshot' => 'Year One', 'class_label' => 'Year 2']);
        $this->assertNotEquals($team->team_id, DB::table('season_teams')->where('season_id', $next)->value('team_id'));
        $this->assertDatabaseHas('season_teams', ['id' => $this->team, 'class_label' => 'Year 1']);
    }

    public function test_ordinary_player_and_coach_cannot_see_unrelated_unpublished_competition_and_identity_reuses(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $first = $this->latest();
        $this->approve((int) $first->id);
        $profile = DB::table('player_profiles')->where('full_name', 'Test Player')->firstOrFail();
        $this->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $first->id])->assertCreated();
        $player = User::where('username', 'testplayer')->firstOrFail();
        $player->update(['must_change_password' => false]);
        $coach = User::factory()->create(['role' => 'coach', 'season_id' => $this->season]);
        $this->post('/committee/teams/'.$this->team.'/coach', ['coach_id' => $coach->id])->assertSessionHasNoErrors();
        $this->post('/committee/competitions', [...$this->rules(), 'name' => 'Unpublished Cup'])->assertSessionHasNoErrors();
        $other = (int) DB::table('competitions')->where('name', 'Unpublished Cup')->value('id');
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $this->post('/committee/competitions/'.$other.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $second = (int) DB::table('squads')->where('competition_id', $other)->value('id');
        $this->as($player)->get('/my/teams')->assertOk()->assertInertia(fn (Assert $p) => $p->has('data.squads', 1)->missing('data.squads.0.current_roster_version_id'));
        $this->as($coach)->get('/my/teams')->assertOk()->assertInertia(fn (Assert $p) => $p->has('data.squads', 1)->missing('data.squads.0.members.0.school_email'));
        $this->as($this->captain)->post('/my/rosters/'.$second, ['version_id' => null, 'revision' => null, 'submit' => true, 'members' => $this->members()])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('player_profiles', 2);
        $this->assertDatabaseHas('player_profiles', ['id' => $profile->id, 'user_id' => $player->id]);
        $this->assertDatabaseCount('internal_eligibility_claims', 4);
        $this->as($player)->get('/my/teams')->assertOk()->assertInertia(fn (Assert $p) => $p->has('data.squads', 1));
        $this->as($coach)->get('/my/teams')->assertOk()->assertInertia(fn (Assert $p) => $p->has('data.squads', 1));
        $this->get('/teams/rosters/'.$second)->assertNotFound();
    }

    public function test_required_roster_fields_invalid_values_conflicting_account_and_exact_deadline(): void
    {
        $this->setupFlow();
        foreach (['full_name', 'jersey_number', 'position'] as $field) {
            $members = $this->members();
            unset($members[1][$field]);
            $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $this->latest()->id, 'revision' => $this->latest()->revision, 'submit' => true, 'members' => $members])->assertSessionHasErrors('members.1.'.$field);
        }
        foreach (['school_email' => 'bad-email', 'student_key' => 'NO-ID', 'jersey_number' => 100, 'position' => 'invalid'] as $field => $value) {
            $members = $this->members();
            $members[1][$field] = $value;
            $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $this->latest()->id, 'revision' => $this->latest()->revision, 'submit' => true, 'members' => $members])->assertSessionHasErrors('members.1.'.$field);
        }
        $foreignSeason = DB::table('seasons')->insertGetId(['name' => 'Other year', 'starts_on' => now()->addYear()->toDateString(), 'ends_on' => now()->addYears(2)->toDateString(), 'status' => 'archived']);
        $foreign = DB::table('player_profiles')->insertGetId(['season_id' => $foreignSeason, 'full_name' => 'Test Player', 'class_label' => 'Year 1', 'public_display_name' => 'Test Player']);
        $members = $this->members();
        $members[1]['player_id'] = $foreign;
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $this->latest()->id, 'revision' => $this->latest()->revision, 'submit' => true, 'members' => $members])->assertSessionHasErrors('members.1.player_id');
        $this->assertDatabaseCount('roster_versions', 1);
        $deadline = now()->addMinute()->startOfSecond();
        DB::table('competitions')->where('id', $this->competition)->update(['registration_deadline' => $deadline]);
        $this->travelTo($deadline);
        $this->submit($this->members());
        $this->approve((int) $this->latest()->id);
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasErrors('general');
        $this->travelBack();
        $coach = User::factory()->create(['role' => 'coach', 'season_id' => $this->season]);
        $this->as($this->committee)->post('/committee/teams/'.$this->team.'/coach', ['coach_id' => $coach->id])->assertSessionHasNoErrors();
        $this->as($coach)->get('/my/teams?team='.$this->team)->assertOk();
        $this->as($this->committee)->post('/committee/teams/'.$this->team.'/revoke', ['kind' => 'coach'])->assertSessionHasNoErrors();
        $this->as($coach)->get('/my/teams?team='.$this->team)->assertForbidden();
    }

    public function test_dedicated_season_details_empty_delete_and_guarded_archive(): void
    {
        $this->setupFlow();
        $this->as($this->committee);
        $this->get('/committee/seasons')->assertOk()->assertInertia(fn (Assert $p) => $p->where('screen', 'seasons')->missing('data.selected'));
        $this->get('/committee/seasons?season='.$this->season)->assertRedirect('/committee/seasons/'.$this->season);
        $this->get('/committee/seasons/'.$this->season)->assertOk()->assertInertia(fn (Assert $p) => $p->where('screen', 'season')->where('data.selected.id', $this->season)->where('data.selected.teams_count', 1)->where('data.selected.competitions_count', 1)->where('data.selected.can_delete', false)->where('data.selected.can_archive', false)->where('data.competitions.0.id', $this->competition)->where('data.competitions.0.entries_count', 0));
        $this->get('/committee/seasons/999999')->assertNotFound();
        $this->patch('/committee/seasons/'.$this->season, ['name' => 'Renamed school season', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()])->assertSessionHasNoErrors()->assertRedirect('/committee/seasons/'.$this->season);
        $this->patch('/committee/seasons/'.$this->season, ['name' => 'Renamed school season', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('ends_on');
        $this->delete('/committee/seasons/'.$this->season)->assertSessionHasErrors('general');
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertSessionHasErrors('general');
        // Passing the registration deadline alone is not tournament completion.
        DB::table('competitions')->where('id', $this->competition)->update(['registration_deadline' => now()->subDay()]);
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertSessionHasErrors('general');
        $this->assertDatabaseHas('seasons', ['id' => $this->season, 'status' => 'registration']);
        $this->post('/committee/seasons', ['name' => 'Empty future season', 'starts_on' => now()->addMonths(2)->toDateString(), 'ends_on' => now()->addMonths(3)->toDateString()])->assertSessionHasNoErrors();
        $empty = (int) DB::table('seasons')->where('name', 'Empty future season')->value('id');
        $this->get('/committee/seasons/'.$empty)->assertInertia(fn (Assert $p) => $p->where('data.selected.can_delete', true)->where('data.selected.can_archive', false)->has('data.competitions', 0));
        $this->post('/committee/seasons/'.$empty.'/archive')->assertSessionHasErrors('general');
        $this->delete('/committee/seasons/'.$empty)->assertRedirect('/committee/seasons');
        $this->assertDatabaseMissing('seasons', ['id' => $empty]);
        $this->assertDatabaseHas('audit_events', ['action_key' => 'season.deleted', 'entity_id' => $empty]);
        // Terminal status is normally provided by the later competition stage.
        DB::table('competitions')->where('id', $this->competition)->update(['status' => 'completed']);
        $this->get('/committee/seasons/'.$this->season)->assertInertia(fn (Assert $p) => $p->where('data.selected.can_archive', true)->where('data.selected.can_delete', false));
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertRedirect('/committee/seasons/'.$this->season);
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertRedirect('/committee/seasons/'.$this->season);
        $this->assertDatabaseHas('seasons', ['id' => $this->season, 'status' => 'archived']);
        $this->assertDatabaseHas('competitions', ['id' => $this->competition, 'status' => 'archived']);
        $this->assertDatabaseHas('season_teams', ['id' => $this->team, 'season_id' => $this->season]);
        $this->assertDatabaseHas('squads', ['id' => $this->squad]);
        $this->assertDatabaseCount('team_assignments', 1);
        $this->assertSame(1, DB::table('audit_events')->where('action_key', 'season.archived')->where('entity_id', $this->season)->count());
        $this->patch('/committee/seasons/'.$this->season, ['name' => 'Cannot change', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()])->assertSessionHasErrors('general');
        $this->post('/committee/competitions', [...$this->rules(), 'name' => 'Denied new event'])->assertSessionHasErrors('general');
        $this->delete('/committee/seasons/'.$this->season)->assertSessionHasErrors('general');
        foreach (['admin', 'coach', 'player'] as $role) {
            $u = User::factory()->create(['role' => $role, 'season_id' => in_array($role, ['coach', 'player'], true) ? $this->season : null]);
            if ($role !== 'admin') {
                $this->as($u)->get('/committee/seasons/'.$this->season)->assertRedirect('/login');

                continue;
            }
            $this->as($u)->get('/committee/seasons/'.$this->season)->assertForbidden();
            $this->delete('/committee/seasons/'.$this->season)->assertForbidden();
            $this->post('/committee/seasons/'.$this->season.'/archive')->assertForbidden();
        }
    }

    public function test_academic_year_closes_all_scoped_accounts_only_after_both_competitions_end(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $version = $this->latest();
        $this->approve((int) $version->id);
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $entry = DB::table('squads')->where('competition_id', $this->competition)->firstOrFail();
        $this->post('/committee/rosters/'.$entry->id.'/publish', ['version_id' => $entry->current_roster_version_id])->assertSessionHasNoErrors();
        $this->post('/committee/competitions', [...$this->rules(), 'name' => 'Monsoon Football Cup'])->assertSessionHasNoErrors();
        $nextCompetition = (int) DB::table('competitions')->where('name', 'Monsoon Football Cup')->value('id');
        $this->post('/committee/competitions/'.$nextCompetition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $this->post('/committee/coaches', ['name' => 'Coach Aung', 'username' => 'coach.aung', 'password' => 'TempPass123'])->assertSessionHasErrors('season_id');
        $this->post('/committee/coaches', ['name' => 'Coach Aung', 'username' => 'coach.aung', 'password' => 'TempPass123', 'season_id' => $this->season])->assertSessionHasNoErrors();
        $coach = User::where('username', 'coach.aung')->firstOrFail();
        $this->post('/committee/teams/'.$this->team.'/coach', ['coach_id' => $coach->id])->assertSessionHasNoErrors();
        $otherSeason = (int) DB::table('seasons')->insertGetId(['name' => 'Next academic year', 'starts_on' => now()->addYear()->toDateString(), 'ends_on' => now()->addYears(2)->toDateString(), 'status' => 'registration']);
        $otherCoach = User::factory()->create(['role' => 'coach', 'season_id' => $otherSeason]);
        $permanentAdmin = User::factory()->create(['role' => 'admin']);
        $this->post('/committee/teams/'.$this->team.'/coach', ['coach_id' => $otherCoach->id])->assertSessionHasErrors('coach_id');
        $this->delete('/committee/seasons/'.$otherSeason)->assertSessionHasErrors('general');
        DB::table('competitions')->where('id', $this->competition)->update(['status' => 'completed']);
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertSessionHasErrors('general');
        $this->assertTrue($coach->fresh()->is_active);
        $this->as($this->captain)->get('/my/teams')->assertOk();
        $this->as($this->committee);
        DB::table('competitions')->where('id', $nextCompetition)->update(['status' => 'completed']);
        $this->get('/committee/seasons/'.$this->season)->assertInertia(fn (Assert $p) => $p->where('data.selected.players_count', 1)->where('data.selected.coaches_count', 1)->where('data.selected.competitions_count', 2)->where('data.selected.can_archive', true));
        foreach ([$coach, $this->captain] as $account) {
            DB::table('sessions')->insert(['id' => 'archive-session-'.$account->id, 'user_id' => $account->id, 'payload' => 'fictional', 'last_activity' => time()]);
        }
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertSessionHasNoErrors();
        $this->post('/committee/seasons/'.$this->season.'/archive')->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('competitions')->where('season_id', $this->season)->where('status', 'archived')->count());
        $this->assertDatabaseHas('season_teams', ['id' => $this->team, 'status' => 'archived']);
        foreach ([$coach, $this->captain] as $account) {
            $this->assertFalse($account->fresh()->is_active);
            $this->assertNotNull($account->fresh()->archived_at);
            $this->assertDatabaseMissing('sessions', ['id' => 'archive-session-'.$account->id]);
        }
        $this->assertTrue($otherCoach->fresh()->is_active);
        $this->assertTrue($permanentAdmin->fresh()->is_active);
        $this->assertTrue($this->committee->fresh()->is_active);
        $this->get('/committee/coaches?status=archived&season='.$this->season)->assertInertia(fn (Assert $p) => $p->where('staff.total', 1)->where('staff.data.0.archived', true));
        $this->patch('/committee/coaches/'.$coach->id.'/status', ['is_active' => true])->assertSessionHasErrors('general');
        $this->put('/committee/coaches/'.$coach->id.'/password', ['password' => 'ResetPass123'])->assertSessionHasErrors('general');
        $this->patch('/committee/coaches/'.$coach->id, ['name' => 'Changed', 'username' => 'changed.coach'])->assertSessionHasErrors('general');
        $this->post('/committee/coaches', ['name' => 'Coach Aung', 'username' => 'new.coach.aung', 'password' => 'TempPass123', 'season_id' => $this->season])->assertSessionHasErrors('season_id');
        $this->post('/committee/coaches', ['name' => 'Coach Aung', 'username' => 'new.coach.aung', 'password' => 'TempPass123', 'season_id' => $otherSeason])->assertSessionHasNoErrors();
        $new = User::where('username', 'new.coach.aung')->firstOrFail();
        $this->assertSame($otherSeason, $new->season_id);
        $this->assertNotSame($coach->id, $new->id);
        $this->as($this->captain->fresh())->get('/my/teams')->assertRedirect('/login');
        $this->post('/login', ['username' => $coach->username, 'password' => 'TempPass123'])->assertSessionHasErrors('username');
        $this->get('/teams/rosters/'.$entry->id)->assertOk()->assertInertia(fn (Assert $p) => $p->has('players', 2));
    }

    public function test_same_names_are_distinct_and_batch_print_metadata_is_private(): void
    {
        $this->setupFlow();
        $rows = $this->members();
        $rows[] = ['player_id' => null, 'full_name' => 'Test Player', 'jersey_number' => 3, 'position' => 'forward'];
        $this->submit($rows);
        $v = $this->latest();
        $this->as($this->committee)->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $v->id])->assertUnprocessable();
        $this->approve((int) $v->id);
        $res = $this->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $v->id])->assertCreated();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $new = collect($res->json('accounts'))->whereNotNull('password');
        $this->assertCount(2, $new);
        $this->assertCount(2, $new->pluck('username')->unique());
        $this->assertDatabaseCount('player_profiles', 3);
        foreach ($new as $row) {
            $this->assertTrue(Hash::check($row['password'], User::where('username', $row['username'])->firstOrFail()->password));
        }
        $this->get('/committee/players?squad='.$this->squad)->assertInertia(fn (Assert $p) => $p->has('data.print_rows', 3)->missing('data.print_rows.0.password')->missing('data.print_rows.0.student_key')->missing('data.print_rows.0.school_email'));
        $this->as($this->captain)->postJson('/committee/rosters/'.$this->squad.'/accounts', ['version_id' => $v->id])->assertForbidden();
    }

    public function test_returned_unissued_name_can_be_corrected_without_rewriting_history(): void
    {
        $this->setupFlow();
        $this->submit($this->members());
        $v = $this->latest();
        $this->as($this->committee)->post('/committee/rosters/'.$this->squad.'/decision', ['version_id' => $v->id, 'decision' => 'return', 'reason' => 'Correct the name'])->assertSessionHasNoErrors();
        $revision = $this->startRevision($this->latest());
        $rows = $this->members();
        $rows[1]['full_name'] = 'Corrected Name';
        $this->submit($rows, (int) $revision->id, (int) $revision->revision);
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $v->id, 'display_name_snapshot' => 'Test Player']);
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $revision->id, 'display_name_snapshot' => 'Corrected Name']);
        $this->assertDatabaseHas('player_profiles', ['id' => $rows[1]['player_id'], 'full_name' => 'Corrected Name', 'season_id' => $this->season]);
    }

    public function test_team_roster_backfill_preserves_existing_competition_snapshot(): void
    {
        $this->setupFlow();
        $team = DB::table('teams')->insertGetId(['name' => 'Legacy team', 'type' => 'internal']);
        $st = DB::table('season_teams')->insertGetId(['season_id' => $this->season, 'team_id' => $team, 'display_name_snapshot' => 'Legacy team', 'class_label' => 'Year 2', 'status' => 'active']);
        $captain = User::factory()->create(['role' => 'player', 'season_id' => $this->season]);
        $profile = DB::table('player_profiles')->insertGetId(['user_id' => $captain->id, 'season_id' => $this->season, 'full_name' => 'Legacy Captain', 'class_label' => 'Year 2', 'public_display_name' => 'Legacy Captain']);
        DB::table('team_assignments')->insert(['season_team_id' => $st, 'user_id' => $captain->id, 'kind' => 'captain', 'granted_by' => $this->committee->id, 'active_slot' => 1, 'starts_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $sq = DB::table('squads')->insertGetId(['season_team_id' => $st, 'competition_id' => $this->competition, 'context' => 'internal', 'scope_key' => "internal:$this->competition:$st", 'status' => 'approved']);
        $version = DB::table('roster_versions')->insertGetId(['squad_id' => $sq, 'version_no' => 2, 'revision' => 3, 'status' => 'approved', 'submitted_by' => $captain->id, 'decided_by' => $this->committee->id]);
        $member = DB::table('roster_members')->insertGetId(['roster_version_id' => $version, 'player_id' => $profile, 'class_label_snapshot' => 'Year 2', 'display_name_snapshot' => 'Legacy Captain', 'jersey_number' => 8, 'position' => 'defender']);
        DB::table('squads')->where('id', $sq)->update(['current_roster_version_id' => $version]);
        $migration = require database_path('migrations/2026_12_30_000001_backfill_team_rosters.php');
        $migration->up();
        $canonical = DB::table('squads')->where('scope_key', 'team:'.$st)->firstOrFail();
        $this->assertNotEquals($canonical->id, $sq);
        $this->assertDatabaseHas('roster_members', ['id' => $member, 'roster_version_id' => $version, 'jersey_number' => 8]);
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $canonical->current_roster_version_id, 'player_id' => $profile, 'jersey_number' => 8]);
        $this->assertDatabaseHas('roster_versions', ['id' => $version, 'revision' => 3, 'version_no' => 2]);
        $this->assertFalse(app(FootballRoster::class)->teamRosterOpen($canonical));
        $migration->up();
        $this->assertSame(1, DB::table('squads')->where('scope_key', 'team:'.$st)->count());
    }

    public function test_captain_cannot_be_removed_or_submitted_without_details(): void
    {
        $this->setupFlow();
        $v = $this->latest();
        $this->as($this->captain)->post('/my/rosters/'.$this->squad, ['version_id' => $v->id, 'revision' => $v->revision, 'submit' => false, 'members' => []])->assertSessionHasErrors('members');
        $members = $this->members();
        $members[0]['jersey_number'] = 0;
        $members[0]['position'] = '';
        $this->post('/my/rosters/'.$this->squad, ['version_id' => $v->id, 'revision' => $v->revision, 'submit' => true, 'members' => $members])->assertSessionHasErrors('members.0.jersey_number');
        $this->assertDatabaseHas('roster_members', ['roster_version_id' => $v->id, 'jersey_number' => 0]);
        $this->submit($this->members());
        $this->approve((int) $this->latest()->id);
        $this->as($this->committee)->get('/committee/teams/'.$this->team)->assertInertia(fn (Assert $p) => $p->where('data.team.team_roster.member_count', 2)->where('data.team.team_roster.issued_count', 1));
        $this->post('/committee/competitions/'.$this->competition.'/register', ['season_team_id' => $this->team])->assertSessionHasNoErrors();
        $this->as($this->captain)->get('/my/rosters/'.$this->squad)->assertInertia(fn (Assert $p) => $p->where('data.squad.is_open',false));
    }

    public function test_team_page_batches_current_rosters_and_empty_teams(): void
    {
        $this->setupFlow();
        $this->as($this->committee);
        for ($i = 1; $i <= 9; $i++) {
            $this->post('/committee/teams', ['season_id' => $this->season, 'name' => 'QA Team '.$i, 'class_label' => 'Year 1', 'min_roster' => 1, 'max_roster' => 99])->assertSessionHasNoErrors();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $response = $this->get('/committee/teams');
            $queries = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $response->assertInertia(fn (Assert $p) => $p->has('data.rows.data', 10)
            ->where('data.rows.data.0.team_roster', null)
            ->where('data.rows.data.9.display_name_snapshot', 'Year One')
            ->where('data.rows.data.9.captain.id', $this->captain->id)
            ->where('data.rows.data.9.team_roster.member_count', 1)
            ->where('data.rows.data.9.team_roster.locked', false));
        $this->assertLessThanOrEqual(30, $queries, 'Team listing should not query each team separately.');
    }

}
