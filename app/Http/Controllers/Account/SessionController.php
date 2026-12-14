<?php

namespace App\Http\Controllers\Account;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Support\Security\LoginHistoryRecorder;
use App\Support\Security\RememberCookie;
use App\Support\Security\SessionLimits;
use App\Support\Security\UserAgents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Account → Where you're signed in: the person's own sessions (a laptop,
 * a phone, a shared office PC they forgot to sign out of) with a way to end
 * one, or all but this one. Ending a session also ends "Keep me signed in"
 * on every browser, so none can sign itself back in.
 */
class SessionController extends Controller
{
    public function index(Request $request, SessionLimits $limits): Response
    {
        $supported = config('session.driver') === 'database';
        $current = $request->session()->getId();

        $sessions = $supported
            ? $this->ownSessions($request, $limits)->map(fn (object $session) => [
                // The session id itself is a credential: only a hash leaves the server.
                'key' => hash('sha256', $session->id),
                'browser' => UserAgents::describe($session->user_agent),
                'user_agent' => $session->user_agent,
                'ip_address' => $session->ip_address,
                'last_activity' => now()->setTimestamp($session->last_activity)->toIso8601String(),
                'signed_in_at' => $session->logged_in_at,
                'is_current' => $session->id === $current,
            ])->values()
            : collect();

        return Inertia::render('Account/Sessions', [
            'supported' => $supported,
            'sessions' => $sessions,
            'idleMinutes' => (int) config('session.lifetime'),
        ]);
    }

    /** Ends one of the person's other sessions. */
    public function destroy(Request $request, string $key, SessionLimits $limits, LoginHistoryRecorder $history): RedirectResponse
    {
        $target = $this->ownSessions($request, $limits)->first(fn (object $session) => hash_equals(hash('sha256', $session->id), $key));

        abort_if($target === null, 404);

        if ($target->id === $request->session()->getId()) {
            return back()->with('error', 'That is the browser you are using - use Sign out instead.');
        }

        $this->end($request, [$target->id], $history);

        return back()->with('status', 'That session was ended.');
    }

    /** Ends every session except the one in use. */
    public function destroyOthers(Request $request, SessionLimits $limits, LoginHistoryRecorder $history): RedirectResponse
    {
        $ids = $this->ownSessions($request, $limits, includeCurrent: false)->pluck('id')->all();

        if ($ids === []) {
            return back()->with('error', 'You are not signed in anywhere else.');
        }

        $this->end($request, $ids, $history);

        return back()->with('status', count($ids) === 1 ? 'Your other session was ended.' : '**'.count($ids).'** other sessions were ended.');
    }

    /**
     * @param  array<int, string>  $ids
     */
    private function end(Request $request, array $ids, LoginHistoryRecorder $history): void
    {
        $user = $request->user();

        foreach ($ids as $id) {
            $history->forceEnd($id, 'user');
        }

        // The remember token was rotated, which would also drop this browser's
        // own "Keep me signed in" cookie. Give it the new one back.
        if (Auth::viaRemember() || $request->session()->get('auth.remembered')) {
            RememberCookie::reissue($user->refresh());
        }

        $this->audit()->record(AuditEvent::SessionEnded, "{$user->name} ended ".count($ids).' of their own '.(count($ids) === 1 ? 'session' : 'sessions'), $user);
    }

    /**
     * The signed-in person's live sessions, newest activity first, each with
     * the time it was signed in (from login history).
     *
     * @return Collection<int, object>
     */
    private function ownSessions(Request $request, SessionLimits $limits, bool $includeCurrent = true): Collection
    {
        $sessions = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->when(! $includeCurrent, fn ($query) => $query->where('id', '!=', $request->session()->getId()))
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity', 'payload'])
            ->reject(fn (object $session) => $limits->payloadExpired($session->payload))
            ->values();

        $logins = DB::table('login_histories')->whereIn('session_id', $sessions->pluck('id')->all())->pluck('logged_in_at', 'session_id');

        return $sessions->each(function (object $session) use ($logins) {
            $session->logged_in_at = isset($logins[$session->id]) ? Carbon::parse($logins[$session->id])->toIso8601String() : null;
        });
    }
}
