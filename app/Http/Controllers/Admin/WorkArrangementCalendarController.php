<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\BiometricPunch;
use App\Models\WorkArrangementWeek;
use App\Support\HR\Dtr\WorkArrangementCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR: the work arrangement calendar (CSC OM No. 26, s. 2026). It shows each
 * week of a year as 10-hour compressed workweek days or 8-hour days, worked
 * out from the holidays, and lets HRD set a week by hand to follow a calendar
 * from the Central Office or a work suspension.
 */
class WorkArrangementCalendarController extends Controller
{
    public function show(Request $request, WorkArrangementCalendar $calendar): Response
    {
        $this->authorize('viewAny', BiometricPunch::class);

        $year = (int) $request->integer('year', (int) today()->year);
        abort_unless($year >= 2020 && $year <= 2100, 404);

        return Inertia::render('Admin/HR/Dtr/WorkCalendar', [
            'year' => $year,
            'weeks' => $calendar->year($year),
            'canManage' => $request->user()->can('manage', BiometricPunch::class),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $data = $request->validate([
            'week_start' => ['required', 'date_format:Y-m-d'],
            'arrangement' => ['required', Rule::in([WorkArrangementWeek::CWW, WorkArrangementWeek::REGULAR])],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        $monday = Carbon::parse($data['week_start']);
        if (! $monday->isMonday()) {
            return back()->withErrors(['week_start' => 'A week starts on a Monday.']);
        }

        WorkArrangementWeek::query()->updateOrCreate(
            ['week_start' => $monday->toDateString()],
            ['arrangement' => $data['arrangement'], 'reason' => $data['reason'] ?: null],
        );
        $this->audit()->record(AuditEvent::WorkScheduleSaved, "Set the work arrangement of the week of {$monday->toFormattedDateString()} to {$data['arrangement']}", null, [
            'week_start' => $monday->toDateString(),
            'arrangement' => $data['arrangement'],
        ]);

        return back()->with('status', 'Saved the week of **'.$monday->format('M j, Y').'**.');
    }

    /** Puts a week back to what the holidays say. */
    public function destroy(Request $request, string $week): RedirectResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $monday = Carbon::parse($week);
        WorkArrangementWeek::query()->whereDate('week_start', $monday)->delete();
        $this->audit()->record(AuditEvent::WorkScheduleSaved, "Reset the work arrangement of the week of {$monday->toFormattedDateString()} to the holidays", null, [
            'week_start' => $monday->toDateString(),
        ]);

        return back()->with('status', 'The week of **'.$monday->format('M j, Y').'** follows the holidays again.');
    }
}
