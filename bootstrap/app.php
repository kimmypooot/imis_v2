<?php

use App\Http\Middleware\EnforceSessionLimits;
use App\Http\Middleware\EnsurePasswordIsCurrent;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordSlowRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleRequestsPerRoute;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First, so its timing covers the whole request (System Health → Slow pages).
        $middleware->web(prepend: [RecordSlowRequests::class]);

        // A connected system's database password (Hub Links Sync) is kept exactly as typed.
        $middleware->trimStrings(except: ['database_password']);

        $middleware->web(append: [
            SecurityHeaders::class,
            EnforceSessionLimits::class,
            EnsurePasswordIsCurrent::class,
            HandleInertiaRequests::class,
        ]);

        // Refuse a forged Host header (see config/app.php, trusted_hosts).
        $middleware->trustHosts(at: fn () => config('app.trusted_hosts'));

        // Behind an HTTPS proxy or tunnel, believe its X-Forwarded-* headers so
        // the app sees https (links, secure cookies, HSTS). Off unless
        // TRUSTED_PROXIES is set: '*' trusts any proxy, so use it only when the
        // app can be reached through the proxy alone.
        $middleware->trustProxies(
            at: ($proxies = env('TRUSTED_PROXIES')) === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', (string) $proxies)))),
        );

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'permission' => EnsureUserHasPermission::class,
            // Each route keeps its own count (see the class).
            'throttle' => ThrottleRequestsPerRoute::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();

            // Leave 500 to Laravel's own debug page locally, so stack
            // traces remain visible in development.
            if ($status === 500 && config('app.debug')) {
                return null;
            }

            $response = match ($status) {
                403 => Inertia::render('Errors/403', [
                    'message' => 'You do not have permission to perform this action.',
                ]),
                404, 419, 429, 500, 503 => Inertia::render('Errors/Show', ['status' => $status]),
                default => null,
            };

            return $response?->toResponse($request)->setStatusCode($status);
        });
    })->create();
