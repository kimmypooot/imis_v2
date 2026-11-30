<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\System\HealthChecks;
use App\Support\System\PerformanceReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → System Health: is everything the IMIS depends on in place and
 * working (database, storage, mail, scheduler, legacy bridge)? The same
 * checks as `imis:health`, plus slow pages and queries over a period,
 * failed background jobs and the server's software. For whoever can see
 * System Settings.
 */
class SystemHealthController extends Controller
{
    public function index(Request $request, HealthChecks $health, PerformanceReport $report): Response
    {
        $this->authorize('viewAny', Setting::class);

        $checks = $health->run();
        $days = PerformanceReport::period($request->query('days'));

        return Inertia::render('Admin/SystemHealth', [
            'checks' => $checks,
            'overall' => HealthChecks::overall($checks),
            'checkedAt' => now()->toIso8601String(),
            'days' => $days,
            'periods' => PerformanceReport::PERIODS,
            'slowCounts' => $report->counts($days),
            'slowPages' => $report->slowPages($days),
            'slowQueries' => $report->slowQueries($days),
            'failedJobs' => $report->failedJobs(),
            'environment' => $report->environment(),
            'slowThreshold' => [
                'ms' => (int) config('performance.slow_request_ms'),
                'queries' => (int) config('performance.slow_request_queries'),
                'query_ms' => (int) config('performance.slow_query_ms'),
            ],
        ]);
    }
}
