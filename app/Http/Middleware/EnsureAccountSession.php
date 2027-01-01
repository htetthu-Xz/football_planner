<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        if (! $user->is_active || ! $user->seasonAccessAllowed() || (int) $request->session()->get('auth_version', 0) !== $user->auth_version) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put(['locale' => $user->locale, 'theme' => $user->theme]);
            Inertia::clearHistory();
            if ($request->expectsJson()) {
                return response()->json(['message' => __('football.session_expired')], 401);
            }

            return redirect()->route('login')->with('status', __('football.session_expired'));
        }
        if ($user->must_change_password && ! $request->routeIs('password.initial.*', 'logout', 'preferences.update')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('football.password_required')], 403);
            }

            return redirect()->route('password.initial.edit');
        }

        $response = $next($request);
        if ($request->is('notifications/feed', 'broadcasting/auth')) {
            $request->session()->reflash();
        }
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
