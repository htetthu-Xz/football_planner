<?php

use App\Http\Middleware\EnsureAccountSession;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up', channels: __DIR__.'/../routes/channels.php')
    ->withMiddleware(function (Middleware $m): void {
        $m->alias(['role' => EnsureRole::class]);
        $m->web(append: [HandleAppearance::class, EnsureAccountSession::class, HandleInertiaRequests::class]);
    })->withExceptions(function (Exceptions $e): void {
        $e->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*') || $r->expectsJson());
        $e->respond(function (Response $response) {
            if (! app()->runningInConsole() && ! request()->expectsJson() && in_array($response->getStatusCode(), [403, 404, 419, 429, 500, 503], true)) {
                $request = request();
                $locale = $request->hasSession() ? $request->session()->get('locale', app()->getLocale()) : app()->getLocale();
                $theme = $request->hasSession() ? $request->session()->get('theme', 'light') : 'light';
                if ($request->hasSession() && $request->user()) {
                    $locale = $request->user()->locale;
                    $theme = $request->user()->theme;
                }
                app()->setLocale(in_array($locale, ['en', 'my'], true) ? $locale : 'en');

                return Inertia::render('ErrorPage', ['status' => $response->getStatusCode(), 'copy' => trans('football'), 'locale' => app()->getLocale(), 'theme' => $theme])->toResponse($request)->setStatusCode($response->getStatusCode());
            }

            return $response;
        });
    })->create();
