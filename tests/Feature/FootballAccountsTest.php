<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FootballAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role = 'admin', array $fields = []): User
    {
        if (in_array($role, ['coach', 'player'], true)) {
            $fields['season_id'] ??= DB::table('seasons')->value('id') ?? DB::table('seasons')->insertGetId(['name' => 'QA academic year', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'status' => 'registration']);
        }

        return User::factory()->create(['role' => $role, ...$fields]);
    }

    private function loginAs(User $u): static
    {
        return $this->actingAs($u)->withSession(['auth_version' => $u->auth_version]);
    }

    public function test_guest_and_closed_registration(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicHome')->where('auth.user', null));
        $this->get('/admin/committee-members')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->post('/register', ['email' => 'unknown@example.org'])->assertStatus(405);
    }

    public function test_feedback_flash_ids_distinguish_identical_messages(): void
    {
        $u = $this->account('committee');
        $this->actingAs($u)->withSession(['auth_version' => $u->auth_version, 'message' => 'Changes saved']);
        $first = $this->get('/dashboard')->assertOk()->inertiaProps('flash');
        $this->withSession(['message' => 'Changes saved']);
        $second = $this->get('/dashboard')->assertOk()->inertiaProps('flash');
        $this->assertSame('Changes saved', $first['message']);
        $this->assertSame($first['message'], $second['message']);
        $this->assertIsString($first['feedback_id']);
        $this->assertIsString($second['feedback_id']);
        $this->assertNotSame($first['feedback_id'], $second['feedback_id']);
        $this->withSession(['message' => null]);
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('flash.feedback_id', null));
    }

    public function test_login_invalid_and_inactive(): void
    {
        $u = $this->account('coach', ['is_active' => false]);
        $this->post('/login', ['username' => $u->username, 'password' => 'DemoPass123'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post('/login', ['username' => 'nonexistent.user', 'password' => 'DemoPass123'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_password_and_session_workflow(): void
    {
        $u = $this->account('coach', ['must_change_password' => true]);
        $this->post('/login', ['username' => $u->username, 'password' => 'DemoPass123'])->assertRedirect('/password/initial');
        $this->get('/dashboard')->assertRedirect('/password/initial');
        $this->get('/admin/committee-members')->assertRedirect('/password/initial');
        $this->get('/password/initial')->assertOk();
        $this->put('/password/initial', ['current_password' => 'wrong', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])->assertSessionHasErrors('current_password');
        $this->put('/password/initial', ['current_password' => 'DemoPass123', 'password' => 'NewPassword123', 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->put('/password/initial', ['current_password' => 'DemoPass123', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])->assertRedirect('/dashboard');
        $u->refresh();
        $this->assertFalse($u->must_change_password);
        $this->assertTrue(Hash::check('NewPassword123', $u->password));
        $this->get('/dashboard')->assertOk();
        $this->get('/admin/committee-members')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_committee_member_access_is_admin_only(): void
    {
        foreach (['committee', 'coach', 'player'] as $role) {
            $this->loginAs($this->account($role));
            $this->get('/admin/committee-members')->assertForbidden();
            $this->post('/admin/committee-members', [])->assertForbidden();
            $this->get('/admin/settings')->assertForbidden();
        }
    }

    public function test_staff_creation_validation_scope_and_sensitive_props(): void
    {
        $admin = $this->account();
        $this->loginAs($admin);
        $base = ['name' => 'Test Member', 'username' => 'qa.member', 'role' => 'committee', 'password' => 'TempPass123'];
        $this->post('/admin/committee-members', [...$base, 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->post('/admin/committee-members', [...$base, 'password' => 'abc'])->assertSessionHasErrors('password');
        $this->post('/admin/committee-members', $base)->assertRedirect('/admin/committee-members');
        $u = User::where('username', $base['username'])->firstOrFail();
        $this->assertTrue($u->must_change_password);
        $this->assertTrue(Hash::check('TempPass123', $u->password));
        $this->post('/admin/committee-members', [...$base, 'username' => strtoupper($base['username'])])->assertSessionHasErrors('username');
        $this->get('/admin/committee-members')->assertInertia(fn (Assert $p) => $p->component('workspace/StaffAccounts')->where('staff.total', 1)->where('staff.data.0.username', $base['username'])->missing('staff.data.0.password')->missing('auth.user.password'));
        $this->patch('/admin/committee-members/'.$admin->id, ['name' => 'Bad', 'username' => 'bad.account', 'role' => 'coach'])->assertNotFound();
        $this->assertDatabaseHas('audit_events', ['action_key' => 'account.created', 'actor_id' => $admin->id, 'entity_id' => $u->id]);
    }

    public function test_update_deactivate_reactivate_and_reset(): void
    {
        $a = $this->account();
        $u = $this->account('committee');
        $this->loginAs($a);
        $this->patch('/admin/committee-members/'.$u->id, ['name' => 'Updated', 'username' => 'updated.coach', 'role' => 'committee'])->assertRedirect();
        $u->refresh();
        $this->assertSame('committee', $u->role);
        $version = $u->auth_version;
        $this->patch('/admin/committee-members/'.$u->id.'/status', ['is_active' => false])->assertRedirect();
        $u->refresh();
        $this->assertFalse($u->is_active);
        $this->assertGreaterThan($version, $u->auth_version);
        $this->patch('/admin/committee-members/'.$u->id.'/status', ['is_active' => true])->assertRedirect();
        $this->put('/admin/committee-members/'.$u->id.'/password', ['password' => 'ResetPass123'])->assertRedirect();
        $u->refresh();
        $this->assertTrue($u->is_active);
        $this->assertTrue($u->must_change_password);
        $this->assertTrue(Hash::check('ResetPass123', $u->password));
        $this->actingAs($u)->withSession(['auth_version' => $version]);
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_events', ['action_key' => 'account.password_reset', 'entity_id' => $u->id]);
    }

    public function test_filter_pagination_and_preferences(): void
    {
        $this->loginAs($a = $this->account());
        User::factory()->count(12)->create(['role' => 'committee']);
        $this->account('coach');
        $this->account('committee', ['name' => 'Unique Search', 'is_active' => false]);
        $this->account('player');
        $this->get('/admin/committee-members')->assertInertia(fn (Assert $p) => $p->where('staff.total', 13)->has('staff.data', 10)->where('summary.active', 12)->where('summary.inactive', 1));
        $this->get('/admin/committee-members?page=2')->assertInertia(fn (Assert $p) => $p->has('staff.data', 3));
        $this->get('/admin/committee-members?status=inactive&q=Unique')->assertInertia(fn (Assert $p) => $p->where('staff.total', 1));
        $this->get('/admin/committee-members?q=NoMatch')->assertInertia(fn (Assert $p) => $p->has('staff.data', 0));
        $this->post('/preferences', ['locale' => 'my', 'theme' => 'dark'])->assertRedirect();
        $this->get('/admin/committee-members')->assertInertia(fn (Assert $p) => $p->where('locale', 'my')->where('theme', 'dark'));
        $this->assertDatabaseHas('users', ['id' => $a->id, 'locale' => 'my', 'theme' => 'dark']);
        $this->post('/preferences', ['locale' => 'invalid', 'theme' => 'blue'])->assertSessionHasErrors(['locale', 'theme']);
    }

    public function test_admin_bootstrap_and_role_whitelist(): void
    {
        $this->artisan('admin:create')->expectsQuestion('Name', 'Bootstrap QA')->expectsQuestion('Username', 'bootstrap.admin')->expectsQuestion('Temporary password', 'Bootstrap123')->expectsQuestion('Confirm password', 'Bootstrap123')->assertSuccessful();
        $u = User::where('username', 'bootstrap.admin')->firstOrFail();
        $this->assertSame('admin', $u->role);
        $this->assertTrue($u->must_change_password);
        $this->assertDatabaseHas('audit_events', ['action_key' => 'account.admin_created', 'entity_id' => $u->id]);
        $this->loginAs($u);
        $this->post('/admin/committee-members', ['name' => 'Player', 'username' => 'player.user', 'role' => 'player', 'password' => 'TempPass123'])->assertRedirect('/password/initial');
        $u->forceFill(['must_change_password' => false])->save();
        $this->loginAs($u);
        $this->post('/admin/committee-members', ['name' => 'Player', 'username' => 'player.user', 'role' => 'player', 'password' => 'TempPass123'])->assertSessionHasErrors('role');
        $this->patch('/admin/committee-members/'.$u->id.'/status', ['is_active' => false])->assertNotFound();
        $this->delete('/profile')->assertStatus(405);
    }

    public function test_rate_limit_and_localized_validation(): void
    {
        $this->withSession(['locale' => 'my']);
        $this->post('/login', ['username' => 'invalid@email', 'password' => ''])->assertSessionHasErrors(['username', 'password']);
        $this->post('/login', ['username' => ['invalid'], 'password' => 'Testing123'])->assertSessionHasErrors('username');
        $this->assertGuest();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'rate.limit', 'password' => 'WrongPass123'])->assertSessionHasErrors('username');
        }
        $this->postJson('/login', ['username' => 'rate.limit', 'password' => 'WrongPass123'])->assertStatus(429);
    }

    public function test_username_auth_for_every_role_and_email_is_not_login(): void
    {
        foreach (['admin', 'committee', 'coach', 'player'] as $role) {
            $u = $this->account($role, ['username' => 'test.'.$role]);
            $this->post('/login', ['username' => strtoupper($u->username), 'password' => 'DemoPass123'])->assertRedirect('/dashboard');
            $this->assertAuthenticatedAs($u);
            $this->get('/profile')->assertInertia(fn (Assert $p) => $p->where('auth.user.username', $u->username)->missing('auth.user.email'));
            $this->post('/logout')->assertRedirect('/');
            $this->post('/login', ['email' => $u->email, 'password' => 'DemoPass123'])->assertSessionHasErrors('username');
            $this->assertGuest();
        }
    }

    public function test_staff_usernames_are_unique_and_password_unchanged_on_edit(): void
    {
        $this->loginAs($this->account());
        $form = ['name' => 'Username QA', 'username' => 'New.Member', 'role' => 'committee', 'password' => 'TempPass123'];
        $this->post('/admin/committee-members', [...$form, 'username' => 'a@b.test'])->assertSessionHasErrors('username');
        $this->post('/admin/committee-members', $form)->assertRedirect('/admin/committee-members');
        $u = User::where('username', 'new.member')->firstOrFail();
        $this->assertNull($u->email);
        $hash = $u->getRawOriginal('password');
        $this->get('/admin/committee-members?q=NEW.MEMBER')->assertInertia(fn (Assert $p) => $p->where('staff.total', 1)->where('staff.data.0.username', 'new.member')->missing('staff.data.0.email'));
        $this->patch('/admin/committee-members/'.$u->id, ['name' => $u->name, 'username' => 'renamed.member', 'role' => 'committee'])->assertRedirect();
        $this->assertSame($hash, $u->fresh()->getRawOriginal('password'));
        $this->assertSame('renamed.member', $u->fresh()->username);
        $this->post('/admin/committee-members', [...$form, 'username' => 'RENAMED.MEMBER'])->assertSessionHasErrors('username');
    }

    public function test_closed_scaffold_routes(): void
    {
        foreach (['/register', '/forgot-password', '/email/verify', '/two-factor-challenge', '/user/confirm-password', '/settings/profile', '/settings/security'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_session_records_revoked_on_status_and_reset(): void
    {
        $committee = $this->account('committee');
        $coach = $this->account('coach');
        $this->loginAs($committee);
        DB::table('sessions')->insert(['id' => 'fictional-coach-session', 'user_id' => $coach->id, 'payload' => 'fictional', 'last_activity' => time()]);
        $this->patch('/committee/coaches/'.$coach->id.'/status', ['is_active' => false])->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => 'fictional-coach-session']);
        $this->patch('/committee/coaches/'.$coach->id.'/status', ['is_active' => true])->assertRedirect();
        DB::table('sessions')->insert(['id' => 'fictional-reset-session', 'user_id' => $coach->id, 'payload' => 'fictional', 'last_activity' => time()]);
        $this->put('/committee/coaches/'.$coach->id.'/password', ['password' => 'ResetPass123'])->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => 'fictional-reset-session']);
    }

    public function test_separate_account_authority_and_role_cannot_be_changed(): void
    {
        $admin = $this->account();
        $member = $this->account('committee', ['username' => 'qa.committee']);
        $other = $this->account('committee');
        $coach = $this->account('coach', ['username' => 'qa.originalcoach']);
        $player = $this->account('player');
        $beforeCoach = $coach->getRawOriginal('password');
        $this->loginAs($admin);
        $this->get('/admin/staff')->assertRedirect('/admin/committee-members');
        $this->get('/admin/committee-members?role=coach')->assertInertia(fn (Assert $p) => $p->where('managedRole', 'committee')->where('staff.total', 2));
        $this->get('/committee/coaches')->assertForbidden();
        $this->post('/committee/coaches', [])->assertForbidden();
        $this->post('/admin/committee-members', ['name' => 'Blocked Coach', 'username' => 'blocked.coach', 'password' => 'TempPass123', 'role' => 'coach'])->assertSessionHasErrors('role');
        foreach ([$coach, $player, $admin] as $target) {
            $this->patch('/admin/committee-members/'.$target->id, ['name' => 'Denied', 'username' => 'denied.name'])->assertNotFound();
            $this->patch('/admin/committee-members/'.$target->id.'/status', ['is_active' => false])->assertNotFound();
            $this->put('/admin/committee-members/'.$target->id.'/password', ['password' => 'ResetPass123'])->assertNotFound();
        }
        $this->patch('/admin/committee-members/'.$member->id, ['name' => 'Denied', 'username' => 'denied.name', 'role' => 'coach'])->assertSessionHasErrors('role');
        $this->assertSame($beforeCoach, $coach->fresh()->getRawOriginal('password'));
        $this->assertTrue($coach->fresh()->is_active);
        $this->assertSame('committee', $member->fresh()->role);
        $this->loginAs($member);
        $this->get('/admin/committee-members')->assertForbidden();
        $this->get('/committee/coaches?role=committee')->assertInertia(fn (Assert $p) => $p->where('managedRole', 'coach')->where('staff.total', 1)->where('staff.data.0.username', 'qa.originalcoach'));
        foreach ([$admin, $member, $other, $player] as $target) {
            $this->patch('/committee/coaches/'.$target->id, ['name' => 'Denied', 'username' => 'denied.name'])->assertNotFound();
            $this->patch('/committee/coaches/'.$target->id.'/status', ['is_active' => false])->assertNotFound();
            $this->put('/committee/coaches/'.$target->id.'/password', ['password' => 'ResetPass123'])->assertNotFound();
        }
        foreach (['admin', 'committee', 'player'] as $role) {
            $this->post('/committee/coaches', ['name' => 'Denied', 'username' => 'deny.'.$role, 'password' => 'TempPass123', 'role' => $role])->assertSessionHasErrors('role');
        }
        $this->post('/committee/coaches', ['name' => 'New Coach', 'username' => 'qa.newcoach', 'password' => 'TempPass123', 'season_id' => $coach->season_id])->assertRedirect('/committee/coaches');
        $new = User::where('username', 'qa.newcoach')->firstOrFail();
        $this->assertSame('coach', $new->role);
        $this->assertTrue($new->must_change_password);
        $this->assertTrue(Hash::check('TempPass123', $new->password));
        $this->patch('/committee/coaches/'.$coach->id, ['name' => 'Original Coach Renamed', 'username' => 'qa.renamedcoach'])->assertRedirect();
        $this->assertSame($beforeCoach, $coach->fresh()->getRawOriginal('password'));
        $this->assertSame('coach', $coach->fresh()->role);
        $this->assertSame('qa.renamedcoach', $coach->fresh()->username);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $member->id, 'entity_id' => $new->id, 'action_key' => 'account.created']);
        foreach ([$coach, $player] as $target) {
            $this->loginAs($target->fresh());
            $this->get('/committee/coaches')->assertForbidden();
            $this->post('/committee/coaches', [])->assertForbidden();
        }
        $this->assertDatabaseCount('users', 6);
    }

    public function test_json_preferences_persist_guest_and_authenticated_choices(): void
    {
        $this->postJson('/preferences', ['locale' => 'my', 'theme' => 'dark'])->assertOk()->assertExactJson(['locale' => 'my', 'theme' => 'dark']);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('locale', 'my')->where('theme', 'dark'));
        $this->postJson('/preferences', ['locale' => 'invalid', 'theme' => 'invalid'])->assertUnprocessable();
        $this->loginAs($a = $this->account());
        $this->postJson('/preferences', ['locale' => 'en', 'theme' => 'light'])->assertOk()->assertExactJson(['locale' => 'en', 'theme' => 'light']);
        $this->assertDatabaseHas('users', ['id' => $a->id, 'locale' => 'en', 'theme' => 'light']);
    }
}
