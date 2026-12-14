<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\HR\Leave\LeaveCardChecks;
use App\Support\HR\Leave\LeaveCredits;
use App\Support\HR\Leave\Supervisors;
use App\Support\HR\PositionTitles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR-6a: everyone's leave credits (legacy hrd/leave-cards.php and
 * hrd/accrual.php) — balances per type, and the monthly accrual and
 * year-start runs (also scheduled; re-running is safe).
 */
class LeaveCreditController extends Controller
{
    public function index(Request $request, LeaveCredits $credits, Supervisors $supervisors): Response
    {
        $this->authorize('viewAny', LeaveType::class);

        $types = $credits->creditTypes();
        $canManage = $request->user()->can('manage', LeaveType::class);
        // The PDS solo-parent prompt is for those who maintain leave settings only.
        // Non-plantilla staff are left off the list; a record with no status stays, so HR can set it.
        $employees = Employee::query()->with(['user.organizationalUnit', 'immediateSupervisor:id,name,position', ...($canManage ? ['pdsProfile'] : [])])->get()
            ->reject(fn (Employee $employee) => $employee->employment_status?->holdsPlantillaItem() === false)
            ->sortBy(fn (Employee $employee) => $employee->user->name, SORT_NATURAL | SORT_FLAG_CASE)->values();

        $lastMonth = today()->subMonthNoOverflow();

        return Inertia::render('Admin/HR/Leave/Credits', [
            'types' => $types->map(fn (LeaveType $type) => ['id' => $type->id, 'code' => $type->code, 'name' => $type->name])->values(),
            'employees' => $employees->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->user->name,
                'position' => PositionTitles::withoutFormer($employee->user->position),
                'photo_url' => $employee->user->profile_photo_url,
                'office' => $employee->user->organizationalUnit?->short_name ?: $employee->user->organizationalUnit?->name,
                'status' => $employee->employment_status?->label() ?? 'Not Set',
                'separated' => $employee->isSeparated(),
                'supervisor' => ($supervisor = $supervisors->for($employee))['name'],
                'supervisor_position' => $supervisor['position'],
                'supervisor_source' => $supervisor['source'],
                'balances' => $credits->balances($employee)->pluck('balance', 'type_id'),
                'pds_solo_parent' => $canManage && $credits->pdsSaysSoloParent($employee),
                'solo_parent' => $credits->soloParentStatus($employee),
            ]),
            'defaults' => ['year' => $lastMonth->year, 'month' => $lastMonth->month, 'start_year' => (int) today()->year],
            'canManage' => $canManage,
        ]);
    }

    /** Inconsistent figures on saved leave cards: whose, and why. */
    public function check(LeaveCardChecks $checks): Response
    {
        $this->authorize('viewAny', LeaveType::class);
        $this->audit()->record(AuditEvent::LeaveCardViewed, 'Viewed the leave card check');

        return Inertia::render('Admin/HR/Leave/Checks', ['problems' => $checks->problems()]);
    }

    public function accrue(Request $request, LeaveCredits $credits): RedirectResponse
    {
        $this->authorize('manage', LeaveType::class);

        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2100'], 'month' => ['required', 'integer', 'between:1,12']]);
        $period = Carbon::create($data['year'], $data['month'], 1);

        if ($period->gt(today()->startOfMonth())) {
            return back()->with('error', 'You can\'t accrue a month that hasn\'t started.');
        }

        $result = $credits->accrueMonth((int) $data['year'], (int) $data['month'], $request->user());
        $this->audit()->record(AuditEvent::LeaveAccrualRun, 'Ran leave accrual for '.$period->format('F Y'), null, $data + $result);

        return back()->with('status', "Accrual for **{$period->format('F Y')}**: **{$result['posted']}** credited, **{$result['already']}** already done, **{$result['not_eligible']}** not eligible, **{$result['card_managed']}** already on their imported leave card.");
    }

    public function startYear(Request $request, LeaveCredits $credits): RedirectResponse
    {
        $this->authorize('manage', LeaveType::class);

        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,'.(today()->year)]]);
        $result = $credits->startYear((int) $data['year'], $request->user());
        $this->audit()->record(AuditEvent::LeaveYearStartRun, "Ran the leave year start for {$data['year']}", null, $data + $result);

        return back()->with('status', "Year **{$data['year']}**: **{$result['granted']}** grants posted, **{$result['lapsed']}** lapsed balances, **{$result['already']}** already done, **{$result['not_eligible']}** not eligible.");
    }
}
