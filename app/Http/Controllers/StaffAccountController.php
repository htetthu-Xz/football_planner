<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\Username;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffAccountController extends Controller
{
    /** @return Builder<User> */
    private function managedAccounts(Request $r): Builder
    {
        return User::where('role', $this->managedRole($r));
    }

    private function managedRole(Request $r): string
    {
        return match ($r->user()?->role) {
            'admin' => 'committee',
            'committee' => 'coach',
            default => abort(403),
        };
    }

    private function target(Request $r, int $id): User
    {
        $u = $this->managedAccounts($r)->whereKey($id)->lockForUpdate()->firstOrFail();
        if (! $u->seasonAccessAllowed()) {
            throw ValidationException::withMessages(['general' => __('football.archived_account_readonly')]);
        }

        return $u;
    }

    public function index(Request $r): Response
    {
        $filters = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['active', 'inactive', 'archived'])], 'season' => ['nullable', 'integer', 'exists:seasons,id']]);
        $q = $this->managedAccounts($r);
        if ($r->filled('q')) {
            $term = trim((string) $r->input('q'));
            $q->where(fn ($x) => $x->where('name', 'like', '%'.$term.'%')->orWhere('username', 'like', '%'.$term.'%'));
        }
        if ($r->filled('status')) {
            if ($r->input('status') === 'archived') {
                $q->whereNotNull('archived_at');
            } else {
                $q->whereNull('archived_at')->where('is_active', $r->input('status') === 'active');
            }
        }
        if ($this->managedRole($r) === 'coach' && $r->filled('season')) {
            $q->where('season_id', $r->integer('season'));
        }
        $staff = $q->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(10)->withQueryString()->through(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'role' => $u->role, 'is_active' => $u->is_active, 'must_change_password' => $u->must_change_password, 'season_id' => $u->season_id, 'season_name' => $u->season_id ? DB::table('seasons')->where('id', $u->season_id)->value('name') : null, 'archived' => $u->archived_at !== null]);

        return Inertia::render('workspace/StaffAccounts', ['staff' => $staff, 'managedRole' => $this->managedRole($r), 'filters' => $filters, 'seasons' => $this->managedRole($r) === 'coach' ? DB::table('seasons')->orderByDesc('starts_on')->get(['id', 'name', 'status']) : [], 'summary' => ['active' => $this->managedAccounts($r)->where('is_active', true)->count(), 'inactive' => $this->managedAccounts($r)->whereNull('archived_at')->where('is_active', false)->count(), 'archived' => $this->managedAccounts($r)->whereNotNull('archived_at')->count()]]);
    }

    public function store(Request $r, AccountSecurity $security): RedirectResponse
    {
        if (is_string($r->input('username'))) {
            $r->merge(['username' => Username::normalize($r->input('username'))]);
        }
        $data = $r->validate(['name' => ['required', 'string', 'max:120'], 'username' => Username::accountRules(), 'role' => ['sometimes', Rule::in([$this->managedRole($r)])], 'password' => AccountSecurity::rules()]);
        if ($this->managedRole($r) === 'coach') {
            $data['season_id'] = $r->validate(['season_id' => ['required', 'integer', Rule::exists('seasons', 'id')->where('status', 'registration')]], ['season_id.required' => __('football.select_active_season'), 'season_id.exists' => __('football.select_active_season')])['season_id'];
        }
        try {
            DB::transaction(function () use ($r, $data, $security) {
                if (isset($data['season_id']) && ! DB::table('seasons')->where('id', $data['season_id'])->where('status', 'registration')->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['season_id' => __('football.select_active_season')]);
                }
                $u = User::create([...$data, 'role' => $this->managedRole($r), 'is_active' => true, 'must_change_password' => true]);
                $security->audit($r->user(), $u, 'account.created', null, $security->state($u));
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => __('validation.unique', ['attribute' => __('football.username')])]);
        }

        return redirect()->route($this->managedRole($r) === 'coach' ? 'coaches.index' : 'committee-members.index')->with('message', __('football.account_created'));
    }

    public function update(Request $r, int $staff, AccountSecurity $security): RedirectResponse
    {
        if (is_string($r->input('username'))) {
            $r->merge(['username' => Username::normalize($r->input('username'))]);
        }
        try {
            DB::transaction(function () use ($r, $staff, $security) {
                $u = $this->target($r, $staff);
                $before = $security->state($u);
                $data = $r->validate(['name' => ['required', 'string', 'max:120'], 'username' => Username::accountRules($u->id), 'role' => ['sometimes', Rule::in([$this->managedRole($r)])]]);
                unset($data['role']);
                $u->fill($data);
                if ($u->isDirty('username')) {
                    $security->revoke($u);
                } else {
                    $u->save();
                }
                $security->audit($r->user(), $u, 'account.updated', $before, $security->state($u));
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => __('validation.unique', ['attribute' => __('football.username')])]);
        }

        return back()->with('message', __('football.account_updated'));
    }

    public function status(Request $r, int $staff, AccountSecurity $security): RedirectResponse
    {
        $data = $r->validate(['is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($r, $staff, $security, $data) {
            $u = $this->target($r, $staff);
            $before = $security->state($u);
            if ($u->is_active === (bool) $data['is_active']) {
                return;
            }
            $u->is_active = (bool) $data['is_active'];
            $security->revoke($u);
            $security->audit($r->user(), $u, $u->is_active ? 'account.reactivated' : 'account.deactivated', $before, $security->state($u));
        });

        return back()->with('message', __('football.status_updated'));
    }

    public function resetPassword(Request $r, int $staff, AccountSecurity $security): RedirectResponse
    {
        $data = $r->validate(['password' => AccountSecurity::rules()]);
        DB::transaction(function () use ($r, $staff, $security, $data) {
            $u = $this->target($r, $staff);
            $before = $security->state($u);
            if ($u->must_change_password && Hash::check($data['password'], $u->password)) {
                return;
            }
            $u->password = $data['password'];
            $u->must_change_password = true;
            $security->revoke($u);
            $security->audit($r->user(), $u, 'account.password_reset', $before, $security->state($u));
        });

        return back()->with('message', __('football.password_reset'));
    }
}
