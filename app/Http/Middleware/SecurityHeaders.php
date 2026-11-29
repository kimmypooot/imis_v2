<?php

namespace App\Http\Middleware;

use App\Support\Security\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline response headers for every web page: no framing by other
 * sites (clickjacking), no MIME sniffing, a tight referrer, and no
 * camera/microphone/location. HSTS is sent only over HTTPS. The
 * Content-Security-Policy (ContentSecurityPolicy) uses a nonce made for
 * each request, which Vite's tags and app.blade.php's inline scripts carry;
 * it reports or enforces as CSP_MODE says. Framing stays limited to this
 * site in every mode.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = ContentSecurityPolicy::mode();
        $nonce = $csp === 'off' ? null : Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        if ($nonce !== null) {
            $headers[ContentSecurityPolicy::headerName()] = ContentSecurityPolicy::header($nonce);
        }

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
