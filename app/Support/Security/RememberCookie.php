<?php

namespace App\Support\Security;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * The "Keep me signed in" cookie. Rotating a user's remember token ends
 * every browser that was kept signed in; these helpers let the browser
 * making the request either keep its own cookie (re-issued with the new
 * token) or drop it.
 */
class RememberCookie
{
    /** Gives the user a new remember token, which ends every kept-signed-in browser. */
    public static function rotate(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    /** Re-issues this browser's cookie for the user's current token (laravel/framework has no public call for it). */
    public static function reissue(User $user): void
    {
        $guard = Auth::guard('web');

        Closure::bind(fn () => $this->queueRecallerCookie($user), $guard, $guard)();
    }

    /** Stops the cookie the framework queued during this request from reaching the browser. */
    public static function discard(): void
    {
        Cookie::unqueue(Auth::guard('web')->getRecallerName());
    }
}
