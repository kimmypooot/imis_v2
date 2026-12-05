<?php

namespace App\Http\Requests\Auth;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Rules\Turnstile;
use App\Support\Audit\AuditLogger;
use App\Support\Security\SecurityPolicy;
use App\Support\Usernames;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Username + password sign-in, as in the legacy IMIS.
 */
class LoginRequest extends FormRequest
{
    /** Failures across all addresses allowed per account, as a multiple of the per-address limit. */
    private const ACCOUNT_LIMIT_FACTOR = 4;

    // How many failures lock sign-in, and for how long, are set on System
    // Settings → Security (SecurityPolicy); 5 and 15 minutes by default,
    // as in the legacy IMIS.

    /** Whether this sign-in was kept signed in (ticked, and the policy allows it for the account). */
    public bool $remembered = false;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['username' => Usernames::normalize($this->input('username'))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:'.Usernames::MAX_LENGTH],
            'password' => ['required', 'string'],
            ...(Turnstile::enabled()
                ? ['cf-turnstile-response' => ['bail', 'required', new Turnstile($this->ip())]]
                : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cf-turnstile-response.required' => 'Please complete the security check.',
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $username = $this->string('username')->value();
        $user = User::where('username', $username)->first();

        // An unknown username still pays for one hash, so response time
        // doesn't reveal which usernames exist.
        if (! $user) {
            Hash::make($this->string('password')->value());
        }

        if (! $user || ! Hash::check($this->string('password'), $user->password)) {
            RateLimiter::hit($this->throttleKey(), SecurityPolicy::lockoutSeconds());
            RateLimiter::hit($this->accountThrottleKey(), SecurityPolicy::lockoutSeconds());

            // Only the attempted username is kept — never the password.
            app(AuditLogger::class)->recordFor(
                null,
                AuditEvent::AuthLoginFailed,
                "Failed sign-in attempt for {$username}",
                $user,
                ['username' => $username, 'reason' => $user ? 'wrong_password' : 'unknown_account'],
            );

            throw ValidationException::withMessages([
                'username' => 'Invalid username or password.',
            ]);
        }

        if (! $user->isActive()) {
            RateLimiter::hit($this->throttleKey(), SecurityPolicy::lockoutSeconds());
            RateLimiter::hit($this->accountThrottleKey(), SecurityPolicy::lockoutSeconds());

            app(AuditLogger::class)->recordFor(
                null,
                AuditEvent::AuthLoginBlocked,
                "Sign-in blocked for inactive account {$user->username}",
                $user,
                ['username' => $user->username, 'reason' => 'inactive_account'],
            );

            throw ValidationException::withMessages([
                'username' => 'This account is inactive. Please contact the system administrator.',
            ]);
        }

        $this->remembered = $this->boolean('remember') && SecurityPolicy::mayRemember($user);

        if ($this->remembered) {
            Auth::guard('web')->setRememberDuration(SecurityPolicy::rememberDays() * 1440);
        }

        Auth::login($user, $this->remembered);
        $user->recordLogin();

        // The legacy IMIS default (12345) must be replaced before anything
        // else: the dashboard opens with the required-change dialog until it is.
        if (SecurityPolicy::isLegacyDefaultPassword($this->string('password')->value())) {
            $user->forceFill(['must_change_password' => true])->save();
            $this->session()->put(SecurityPolicy::CHANGE_REASON_SESSION_KEY, SecurityPolicy::LEGACY_PASSWORD);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->accountThrottleKey());
    }

    /**
     * Ensure the login request is not rate limited. The remaining lockout
     * time is flashed so the login page can show a live countdown, like
     * the legacy one.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $perClient = RateLimiter::tooManyAttempts($this->throttleKey(), SecurityPolicy::maxLoginAttempts());
        $perAccount = RateLimiter::tooManyAttempts($this->accountThrottleKey(), SecurityPolicy::maxLoginAttempts() * self::ACCOUNT_LIMIT_FACTOR);

        if (! $perClient && ! $perAccount) {
            return;
        }

        event(new Lockout($this));

        $seconds = max(
            $perClient ? RateLimiter::availableIn($this->throttleKey()) : 0,
            $perAccount ? RateLimiter::availableIn($this->accountThrottleKey()) : 0,
        );
        $this->session()->flash('lockout_seconds', $seconds);

        throw ValidationException::withMessages([
            'username' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate($this->string('username')->lower().'|'.$this->ip());
    }

    /**
     * The same account from any address, so rotating IPs can't keep
     * guessing at one username.
     */
    public function accountThrottleKey(): string
    {
        return 'login-account|'.Str::transliterate($this->string('username')->lower()->value());
    }
}
