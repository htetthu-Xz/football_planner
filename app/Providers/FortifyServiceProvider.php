<?php

namespace App\Providers;

use App\Http\Requests\FootballLoginRequest;
use App\Models\User;
use App\Services\Username;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Fortify::ignoreRoutes();
        $this->app->bind(LoginRequest::class, FootballLoginRequest::class);
        $this->app->singleton(LoginResponse::class, fn () => new class implements LoginResponse
        {
            public function toResponse($request)
            {
                $request->session()->forget('url.intended');

                return redirect()->route($request->user()->must_change_password ? 'password.initial.edit' : 'dashboard');
            }
        });
    }

    public function boot(): void
    {
        Fortify::loginView(fn () => Inertia::render('auth/SignIn'));
        Fortify::authenticateUsing(function (Request $request) {
            $request->merge(['remember' => false]);
            $username = Username::normalize((string) $request->input('username'));
            $user = User::where('username', $username)->first();
            // An account's status and existence are not disclosed by credential errors.
            if ($user && Hash::check((string) $request->input('password'), $user->password) && $user->is_active && $user->seasonAccessAllowed()) {
                return $user;
            }
            if (! $user) {
                Hash::check((string) $request->input('password'), '$2y$12$7x/67I8rPDUI9agOtBO6c.FvC5nEJqoQbX88TA2P8Ui0cVh3mLXjq');
            }

            return null;
        });
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by((is_string($request->input('username')) ? Username::normalize($request->input('username')) : 'invalid').'|'.$request->ip()));
        Event::listen(Login::class, function (Login $event) {
            $request = request();
            if (! $request->hasSession()) {
                return;
            }
            $user = $event->user;
            if (! $user instanceof User) {
                return;
            }
            $request->session()->put('auth_version', $user->auth_version);
            $locale = $request->session()->get('locale');
            $theme = $request->session()->get('theme');
            if (in_array($locale, ['en', 'my'], true)) {
                $user->locale = $locale;
            }
            if (in_array($theme, ['light', 'dark'], true)) {
                $user->theme = $theme;
            }
            if ($user->isDirty()) {
                $user->save();
            }
        });
    }
}
