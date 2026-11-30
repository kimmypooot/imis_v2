<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Browsers post here what the Content-Security-Policy blocked (or, in
 * report-only mode, would have blocked): written to the log so the policy
 * can be checked before it is enforced. Public, without a CSRF token (a
 * browser sends these on its own) and rate-limited; only the parts of a
 * report that say what was blocked are kept, each cut short, and the page
 * address loses its query string.
 */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $report = json_decode((string) $request->getContent(), true);
        $report = is_array($report) ? ($report['csp-report'] ?? $report) : [];

        if (is_array($report)) {
            $field = fn (string $key) => Str::limit((string) ($report[$key] ?? ''), 300);

            Log::warning('Content-Security-Policy violation', [
                'page' => Str::before($field('document-uri'), '?'),
                'directive' => $field('effective-directive') ?: $field('violated-directive'),
                'blocked' => $field('blocked-uri'),
                'source' => $field('source-file'),
                'line' => (int) ($report['line-number'] ?? 0),
                'mode' => $field('disposition'),
            ]);
        }

        return response()->noContent();
    }
}
