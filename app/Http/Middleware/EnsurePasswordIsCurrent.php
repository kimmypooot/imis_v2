<?php

namespace App\Http\Middleware;

use App\Support\Security\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A password that must be changed first: older than the expiry set on
 * System Settings → Security, set by a Super Administrator, or the legacy
 * IMIS default (12345) used to sign in, the last two through
 * `must_change_password`. Every page sends them to the dashboard,
 * which opens with a dialog that can't be dismissed (behind a blur) until
 * they choose a new one. Change Password, signing out and the session
 * heartbeat still work; anything else is refused.
 */
class EnsurePasswordIsCurrent
{
    private const ALLOWED_ROUTES = ['account.password.edit', 'account.password.update', 'logout', 'session.heartbeat'];

    /** Where the required-change dialog opens. */
    private const HOLDING_ROUTE = 'dashboard';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $request->routeIs(...self::ALLOWED_ROUTES) || ! SecurityPolicy::mustChangePassword($user)) {
            return $next($request);
        }

        if ($request->routeIs(self::HOLDING_ROUTE) && $request->isMethod('GET') && ! $request->expectsJson()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            $message = $user->must_change_password
                ? 'Your password was set by an administrator. Please choose a new one.'
                : 'Your password has expired. Please choose a new one.';

            return response()->json(['message' => $message], 403);
        }

        return redirect()->route(self::HOLDING_ROUTE);
    }
}
