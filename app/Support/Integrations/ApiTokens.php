<?php

namespace App\Support\Integrations;

use App\Enums\ApiIntegration;
use App\Models\ApiToken;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The one place a connected system's bearer token is checked, issued and
 * revoked. A token is accepted when it matches an unrevoked, unexpired
 * token issued on the Integration Tokens page, or — while
 * `ACCEPT_ENV_API_TOKENS` is on — the system's legacy `.env` secret, which
 * never expires. Each use of a `.env` secret is noted, so System Health can
 * say which systems still rely on one before they are switched off.
 */
class ApiTokens
{
    private const ENV_TOKEN_USED = 'api-env-token-used:';

    public function authorize(ApiIntegration $integration, ?string $bearer, ?string $ip = null): bool
    {
        $bearer = (string) $bearer;

        if ($bearer === '') {
            return false;
        }

        $legacy = self::acceptsEnvTokens() ? (string) config($integration->configKey()) : '';

        if ($legacy !== '' && hash_equals($legacy, $bearer)) {
            $this->noteEnvTokenUse($integration);

            return true;
        }

        $token = ApiToken::query()
            ->where('integration', $integration->value)
            ->where('token_hash', hash('sha256', $bearer))
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if ($token === null) {
            return false;
        }

        // Once a minute is enough to answer "is this token still in use?"
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $ip])->saveQuietly();
        }

        return true;
    }

    /**
     * @return array{0: ApiToken, 1: string} the stored token and its plain text (shown once)
     */
    public function issue(ApiIntegration $integration, string $name, ?User $by, ?DateTimeInterface $expiresAt): array
    {
        $plain = 'imis_'.Str::random(48);

        $token = ApiToken::query()->create([
            'integration' => $integration,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'token_hint' => substr($plain, 0, 9),
            'expires_at' => $expiresAt,
            'created_by' => $by?->id,
        ]);

        return [$token, $plain];
    }

    public function revoke(ApiToken $token, ?User $by): void
    {
        if ($token->isRevoked()) {
            return;
        }

        $token->forceFill(['revoked_at' => now(), 'revoked_by' => $by?->id])->save();
    }

    /**
     * Whether `.env` secrets are accepted at all (ACCEPT_ENV_API_TOKENS).
     * Switched off once every system uses an issued, expiring token.
     */
    public static function acceptsEnvTokens(): bool
    {
        return (bool) config('services.accept_env_api_tokens', true);
    }

    /**
     * Whether the integration's `.env` secret is set and still accepted.
     */
    public function hasLegacySecret(ApiIntegration $integration): bool
    {
        return self::acceptsEnvTokens() && (string) config($integration->configKey()) !== '';
    }

    /**
     * When the integration last signed in with its `.env` secret (null if
     * not since the cache was last cleared).
     */
    public function envTokenLastUsed(ApiIntegration $integration): ?Carbon
    {
        $at = Cache::get(self::ENV_TOKEN_USED.$integration->value);

        return $at ? Carbon::parse($at) : null;
    }

    /**
     * The integrations that still accept a never-expiring `.env` secret,
     * with when each was last used.
     *
     * @return list<array{integration: ApiIntegration, last_used: ?Carbon}>
     */
    public function envTokensStillAccepted(): array
    {
        return collect(ApiIntegration::cases())
            ->filter(fn (ApiIntegration $integration) => $this->hasLegacySecret($integration))
            ->map(fn (ApiIntegration $integration) => ['integration' => $integration, 'last_used' => $this->envTokenLastUsed($integration)])
            ->values()
            ->all();
    }

    /** Notes a `.env` secret's use, at most once a minute. */
    private function noteEnvTokenUse(ApiIntegration $integration): void
    {
        $key = self::ENV_TOKEN_USED.$integration->value;
        $last = Cache::get($key);

        if ($last === null || Carbon::parse($last)->lt(now()->subMinute())) {
            Cache::forever($key, now()->toIso8601String());
        }
    }
}
