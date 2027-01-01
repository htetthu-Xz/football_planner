<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function initial(Request $r): RedirectResponse|Response
    {
        if (! $r->user()->must_change_password) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/SetPassword');
    }

    public function profile(): Response
    {
        return Inertia::render('workspace/Profile');
    }

    public function update(Request $r, AccountSecurity $security): RedirectResponse
    {
        $data = $r->validate(['current_password' => ['required', 'string', 'max:128'], 'password' => [...AccountSecurity::rules(), 'confirmed', 'different:current_password']]);
        $id = $r->user()->id;
        $sessionId = $r->session()->getId();
        $initial = $r->user()->must_change_password;
        $version = DB::transaction(function () use ($id, $data, $security, $sessionId) {
            $u = User::lockForUpdate()->findOrFail($id);
            if (! $u->is_active || $u->auth_version !== (int) request()->session()->get('auth_version')) {
                abort(403);
            }
            if (! Hash::check($data['current_password'], $u->password)) {
                throw ValidationException::withMessages(['current_password' => __('football.current_password_invalid')]);
            }
            $before = $security->state($u);
            $u->password = $data['password'];
            $u->must_change_password = false;
            $security->revoke($u, $sessionId);
            $security->audit($u, $u, 'account.password_changed', $before, $security->state($u));

            return $u->auth_version;
        });
        $r->user()->refresh();
        $r->session()->put('auth_version', $version);
        $r->session()->regenerate();

        return redirect()->route($initial ? 'dashboard' : 'profile.edit')->with('message', __('football.password_changed'));
    }
}
