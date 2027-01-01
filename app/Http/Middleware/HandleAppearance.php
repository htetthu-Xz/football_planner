<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()->locale ?? $request->session()->get('locale', 'en');
        $theme = $request->user()->theme ?? $request->session()->get('theme', 'light');
        $locale = in_array($locale, ['en', 'my'], true) ? $locale : 'en';
        $theme = in_array($theme, ['light', 'dark'], true) ? $theme : 'light';
        app()->setLocale($locale);
        View::share('appearance', $theme);
        View::share('footballLocale', $locale);
        $response = $next($request);
        if ($request->routeIs('logout')) {
            $request->session()->put(['locale' => $locale, 'theme' => $theme]);
            Inertia::clearHistory();
        }

        return $response;
    }
}
