<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Vite;

/**
 * The Content-Security-Policy for IMIS pages (sent by SecurityHeaders).
 *
 * - Scripts: this site, inline only with the request's nonce (the theme and
 *   boot scripts in app.blade.php, and Vite's tags), and Cloudflare
 *   Turnstile on the sign-in page. Nothing injected into a page can run.
 * - Styles allow inline: Vue's `:style` bindings and the inlined boot
 *   styles need it, and a style cannot run code.
 * - Images also from data: and blob: (QR codes, signatures, photo
 *   previews); no plugins (`object-src`); only this site may frame IMIS.
 * - No `form-action`: browsers apply it to the redirect after a form too,
 *   and signing out continues to connected systems' sign-out pages.
 *
 * CSP_MODE (config `app.csp_mode`): "report-only" (the default) only
 * reports what would be blocked, to `/csp-report`; "enforce" blocks it;
 * "off" sends the old framing-only policy.
 */
class ContentSecurityPolicy
{
    private const TURNSTILE = 'https://challenges.cloudflare.com';

    public static function mode(): string
    {
        $mode = (string) config('app.csp_mode', 'report-only');

        return in_array($mode, ['off', 'report-only', 'enforce'], true) ? $mode : 'report-only';
    }

    /** The response header to send the policy in. */
    public static function headerName(): string
    {
        return self::mode() === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
    }

    public static function header(string $nonce): string
    {
        // The Vite dev server, while it runs (local development only).
        $dev = [];
        if (Vite::isRunningHot()) {
            $hot = rtrim((string) file_get_contents(Vite::hotFile()));
            $dev = [$hot, preg_replace('#^http#', 'ws', $hot)];
        }

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", self::TURNSTILE, ...$dev],
            'style-src' => ["'self'", "'unsafe-inline'", ...$dev],
            'img-src' => ["'self'", 'data:', 'blob:', ...$dev],
            'font-src' => ["'self'", 'data:', ...$dev],
            'connect-src' => ["'self'", ...$dev],
            'frame-src' => ["'self'", self::TURNSTILE],
            'worker-src' => ["'self'"],
            'manifest-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'report-uri' => ['/csp-report'],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $directive) => $directive.' '.implode(' ', array_unique($sources)))
            ->implode('; ');
    }
}
