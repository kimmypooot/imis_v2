<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\HR\CutoverReadiness;
use App\Support\HR\HrDashboard;
use App\Support\HR\HrMonth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The Human Resources dashboard at `/admin/hr`, the landing page of the HR
 * area — separate from the system administration dashboard (`/admin`).
 * Anyone with an HR permission (`access-hr`) can open it; the analytics
 * (HrDashboard) need `employees.view` and are null without it.
 */
class HrDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('access-hr');

        $user = $request->user();
        $month = app(HrMonth::class);

        return Inertia::render('Admin/HR/Dashboard', [
            'hr' => fn () => $this->analytics($user),
            'readiness' => fn () => $this->readiness($user),
            // The banner: what is waiting on HR and this month's steps. With the page when the
            // month's figures are cached (the scheduler keeps them so); otherwise just after it.
            'month' => $month->isReady()
                ? fn () => $month->for($user)
                : Inertia::defer(fn () => $month->for($user)),
            'generatedAt' => now()->toIso8601String(),
        ]);
    }

    /**
     * What is left before the legacy LMS and ldms can be retired, for those
     * who may open the Cutover Readiness page; null once nothing blocks, or
     * if the checks cannot run (e.g. no legacy connection). The counts are
     * the same for everyone and take a moment, so they are kept for a few
     * minutes.
     *
     * @return array{remaining: int, total: int}|null
     */
    private function readiness(User $user): ?array
    {
        if (! $user->can('manage', LeaveType::class)) {
            return null;
        }

        $counts = Cache::remember('hr-cutover-readiness', 300, function (): array {
            try {
                $checks = collect(app(CutoverReadiness::class)->checks());
            } catch (Throwable) {
                return ['remaining' => 0, 'total' => 0];
            }

            return ['remaining' => $checks->where('status', 'todo')->count(), 'total' => $checks->count()];
        });

        return $counts['remaining'] > 0 ? $counts : null;
    }

    /**
     * The HR analytics name people and show birthdays and ages, so viewing
     * them is audited — once a day per viewer, as the dashboard is opened
     * and refreshed often.
     *
     * @return array<string, mixed>|null
     */
    private function analytics(User $user): ?array
    {
        $hr = (new HrDashboard($user))->build();

        if ($hr !== null && Cache::add("hr-dashboard-viewed:{$user->id}:".today()->toDateString(), true, now()->endOfDay())) {
            $this->audit()->record(AuditEvent::HrDashboardViewed, 'Viewed the HR dashboard');
        }

        return $hr;
    }
}
