<?php

namespace App\Support\Hub;

use App\Models\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Connects a Laravel system to the IMIS hub from Manage Systems, so nobody
 * has to edit `SSO_HUB_HOSTS` or work out the system's settings by hand.
 *
 * A connected system's launches carry a sign-in token (LegacySso), bound to
 * the `host[:port]` of its URL. Connecting also clears its roles' launch URLs
 * on other hosts (left over from the legacy subsystem; a role's launch URL
 * wins over the system's) and can start its Executive Dashboard summary feed.
 * The settings the system needs come back as a ready `.env` block.
 * `SSO_HUB_HOSTS` keeps working alongside.
 */
class HubConnection
{
    /** Where every hub system serves its summary feed (docs/executive-feed.md). */
    public const FEED_PATH = '/api/imis/summary';

    /** @var list<string>|null */
    private ?array $connectedAuthorities = null;

    /**
     * The `host[:port]` a URL's token is bound to, lowercased; '' if none.
     */
    public static function authority(?string $url): string
    {
        $host = Str::lower((string) parse_url((string) $url, PHP_URL_HOST));
        $port = parse_url((string) $url, PHP_URL_PORT);

        return $host === '' ? '' : $host.($port ? ':'.$port : '');
    }

    /**
     * Whether launches to this URL get a hub sign-in token: its host is in
     * `SSO_HUB_HOSTS` or is a connected system's.
     */
    public function handles(string $url): bool
    {
        $authority = self::authority($url);

        if ($authority === '') {
            return false;
        }

        $this->connectedAuthorities ??= Application::query()
            ->whereNotNull('hub_connected_at')
            ->whereNotNull('url')
            ->pluck('url')
            ->map(self::authority(...))
            ->filter()
            ->values()
            ->all();

        return in_array($authority, [...array_map(Str::lower(...), config('legacy.sso.hub_hosts')), ...$this->connectedAuthorities], true);
    }

    /**
     * Connects the system. With $feed, its summary feed address is set (the
     * standard path, unless one is set already) and a new key made, which
     * is returned: it is shown once and never again.
     *
     * @return array{feed_key: string|null, cleared_launch_urls: int}
     */
    public function connect(Application $application, bool $feed): array
    {
        $authority = self::authority($application->url);
        $feedKey = $feed ? Str::random(48) : null;

        $cleared = DB::transaction(function () use ($application, $authority, $feedKey) {
            $application->forceFill(['hub_connected_at' => $application->hub_connected_at ?? now()]);

            if ($feedKey !== null) {
                $application->forceFill([
                    'feed_url' => $application->feed_url ?: self::origin($application->url).self::FEED_PATH,
                    'feed_key' => $feedKey,
                ]);
            }

            $application->save();

            $cleared = 0;

            foreach ($application->roles()->whereNotNull('launch_url')->get() as $role) {
                if (self::authority($role->launch_url) !== $authority) {
                    $role->forceFill(['launch_url' => null])->save();
                    $cleared++;
                }
            }

            return $cleared;
        });

        $this->connectedAuthorities = null;

        return ['feed_key' => $feedKey, 'cleared_launch_urls' => $cleared];
    }

    /**
     * Launches stop carrying a token (unless `SSO_HUB_HOSTS` still lists the
     * host). The feed and roles are left as they are.
     */
    public function disconnect(Application $application): void
    {
        $application->forceFill(['hub_connected_at' => null])->save();
        $this->connectedAuthorities = null;
    }

    /**
     * Whether the host comes from `SSO_HUB_HOSTS`, so disconnecting here
     * alone would not stop its tokens.
     */
    public function listedInConfig(Application $application): bool
    {
        $authority = self::authority($application->url);

        return $authority !== '' && in_array($authority, array_map(Str::lower(...), config('legacy.sso.hub_hosts')), true);
    }

    /**
     * The `IMIS_*` settings for the system's `.env`. The feed key is filled
     * only right after it was made; otherwise its line says where it is.
     *
     * @return list<array{key: string, value: string, note: string}>
     */
    public function environment(Application $application, ?string $feedKey = null): array
    {
        $imis = rtrim((string) config('app.url'), '/');

        $lines = [
            ['key' => 'IMIS_SSO_URL', 'value' => $imis.'/'.ltrim((string) config('legacy.sso.validate_path'), '/'), 'note' => 'Where the system redeems the sign-in token.'],
            ['key' => 'IMIS_SSO_AUDIENCE', 'value' => self::authority($application->url), 'note' => 'This system\'s host[:port], as IMIS binds its tokens.'],
            ['key' => 'IMIS_PORTAL_URL', 'value' => $imis, 'note' => 'Where signed-out people are sent to open the system from IMIS.'],
            ['key' => 'IMIS_ASSET_ORIGIN', 'value' => self::origin($imis), 'note' => 'Allowed origin of IMIS photos.'],
        ];

        if (filled($application->feed_url)) {
            $lines[] = [
                'key' => 'IMIS_FEED_KEY',
                'value' => $feedKey ?? '',
                'note' => $feedKey ? 'Shown this once.' : 'Already in the system\'s .env; a new one is made on Executive Dashboard → Settings.',
            ];
        }

        return $lines;
    }

    private static function origin(?string $url): string
    {
        $scheme = parse_url((string) $url, PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.self::authority($url);
    }
}
