<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\SlowRequest;
use App\Support\System\HealthChecks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → System Health: is everything the IMIS depends on in place and
 * working (database, storage, mail, scheduler, legacy bridge)? The same
 * checks as `imis:health`. For whoever can see System Settings.
 */
class SystemHealthController extends Controller
{
    public function index(HealthChecks $health): Response
    {
        $this->authorize('viewAny', Setting::class);

        $checks = $health->run();

        return Inertia::render('Admin/SystemHealth', [
            'checks' => $checks,
            'overall' => HealthChecks::overall($checks),
            'checkedAt' => now()->toIso8601String(),
            'slowPages' => $this->slowPages(),
            'slowThreshold' => ['ms' => (int) config('performance.slow_request_ms'), 'queries' => (int) config('performance.slow_request_queries')],
        ]);
    }

    /**
     * The pages that were slow in the last 7 days, slowest first: how often,
     * the average and worst time, and the most queries one request ran.
     *
     * @return array<int, array{method: string, route: string, count: int, avg_ms: int, max_ms: int, max_queries: int, last_at: ?string}>
     */
    private function slowPages(): array
    {
        if (! Schema::hasTable('slow_requests')) {
            return [];
        }

        return SlowRequest::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('method, route, count(*) as hits, avg(duration_ms) as avg_ms, max(duration_ms) as max_ms, max(queries) as max_queries, max(created_at) as last_at')
            ->groupBy('method', 'route')
            ->orderByDesc('max_ms')
            ->limit(15)
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'method' => $row->method,
                'route' => '/'.ltrim($row->route, '/'),
                'count' => (int) $row->hits,
                'avg_ms' => (int) round((float) $row->avg_ms),
                'max_ms' => (int) $row->max_ms,
                'max_queries' => (int) $row->max_queries,
                'last_at' => $row->last_at ? Carbon::parse($row->last_at)->toIso8601String() : null,
            ])
            ->all();
    }
}
