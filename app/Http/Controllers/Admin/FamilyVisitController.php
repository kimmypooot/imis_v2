<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\HR\PositionTitles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who is eligible for the Family Visit Privilege (CESB Resolution No. 815,
 * s. 2010, as amended), in one list. HRD switch each person on or off here
 * instead of opening every leave card.
 */
class FamilyVisitController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LeaveType::class);

        $employees = Employee::query()->withActiveAccount()->with('user.organizationalUnit')->whereNull('separation_date')->get()
            ->sortBy(fn (Employee $employee) => $employee->user->name, SORT_NATURAL | SORT_FLAG_CASE)->values();

        return Inertia::render('Admin/HR/Leave/FamilyVisit', [
            'employees' => $employees->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->user->name,
                'photo_url' => $employee->user->profile_photo_url,
                'position' => PositionTitles::withoutFormer($employee->user->position),
                'office' => $employee->user->organizationalUnit?->short_name ?: $employee->user->organizationalUnit?->name,
                'eligible' => $employee->family_visit_eligible,
            ]),
            'canManage' => $request->user()->can('manage', LeaveType::class),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('manageLeave', $employee);

        $data = $request->validate(['eligible' => ['required', 'boolean']]);
        $employee->forceFill(['family_visit_eligible' => $data['eligible']])->save();

        $this->audit()->record(AuditEvent::LeaveSettingsUpdated, ($data['eligible'] ? 'Marked' : 'Unmarked')." {$employee->user->name} as eligible for the Family Visit Privilege", $employee, ['fields' => ['family_visit_eligible']]);

        return back();
    }
}
