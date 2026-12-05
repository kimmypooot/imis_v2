<?php

namespace App\Http\Controllers\Account;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Support\Security\LoginHistoryRecorder;
use App\Support\Security\RememberCookie;
use App\Support\Security\SecurityPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Account/Password', [
            'requirements' => SecurityPolicy::passwordRequirements(),
            'expired' => SecurityPolicy::passwordExpired($request->user()),
            'expiryDays' => SecurityPolicy::expiryDays(),
            'setByAdmin' => $request->user()->must_change_password,
        ]);
    }

    /**
     * Changes the signed-in user's own password. The password is hashed by
     * the model cast and never logged. Someone who had to change it (an
     * expired, administrator-set or below-policy password) goes on to the dashboard.
     */
    public function update(UpdatePasswordRequest $request, LoginHistoryRecorder $history): RedirectResponse
    {
        $user = $request->user();
        $wasExpired = SecurityPolicy::mustChangePassword($user);
        $user->update(['password' => $request->validated('password')]);

        // Every other browser is signed out; this one stays, with its
        // "Keep me signed in" cookie re-issued (it carries the old password).
        $others = $history->endAll($user, $request->session()->getId());

        if (Auth::viaRemember() || $request->session()->get('auth.remembered')) {
            RememberCookie::reissue($user->refresh());
        }
        $request->session()->forget(SecurityPolicy::CHANGE_REASON_SESSION_KEY);

        $this->audit()->record(AuditEvent::UserPasswordChanged, "{$user->name} changed their password".($others > 0 ? " and was signed out of {$others} other ".($others === 1 ? 'session' : 'sessions') : ''), $user);

        return ($wasExpired ? redirect()->route('dashboard') : back())
            ->with('status', 'Your password has been changed.');
    }
}
