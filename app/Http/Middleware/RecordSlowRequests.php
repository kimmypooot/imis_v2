<?php

namespace App\Http\Middleware;

use App\Models\SlowRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Times each web request and counts its database queries; one that takes
 * longer than `performance.slow_request_ms` or runs more than
 * `performance.slow_request_queries` is recorded for System Health → Slow
 * pages. Only the method and route pattern are kept (never the user, the
 * URL's IDs or its query string). Recording never gets in the way of the
 * page: if it fails, the request goes on as if nothing happened.
 */
class RecordSlowRequests
{
    private int $queries = 0;

    private bool $listening = false;

    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $this->queries = 0;

        if (! $this->listening) {
            DB::listen(function () {
                $this->queries++;
            });
            $this->listening = true;
        }

        $response = $next($request);

        $milliseconds = (int) round((hrtime(true) - $started) / 1_000_000);
        $tooSlow = $milliseconds >= (int) config('performance.slow_request_ms');
        $tooManyQueries = $this->queries > (int) config('performance.slow_request_queries');

        if (($tooSlow || $tooManyQueries) && config('performance.record_slow_requests')) {
            $this->record($request, $milliseconds);
        }

        return $response;
    }

    private function record(Request $request, int $milliseconds): void
    {
        try {
            SlowRequest::query()->create([
                'method' => $request->method(),
                'route' => mb_substr($request->route()?->uri() ?? 'unmatched', 0, 255),
                'duration_ms' => $milliseconds,
                'queries' => $this->queries,
            ]);
        } catch (Throwable) {
            // Recording is a nice-to-have: never fail the page over it.
        }
    }
}
