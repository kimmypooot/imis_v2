<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\DtrAdjustment;
use App\Models\Employee;
use App\Notifications\HrUpdate;
use App\Support\HR\Dtr\DtrAdjustments;
use App\Support\HR\Dtr\DtrDownload;
use App\Support\HR\Dtr\DtrSheets;
use App\Support\HR\Dtr\DtrSignatures;
use App\Support\HR\Dtr\DtrWorkbook;
use App\Support\Notifications\NotificationTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR for HRD: someone's monthly Daily Time Record (`dtr.view` or
 * `dtr.manage`), one sheet per office served that month, and HRD's
 * adjustments (`dtr.manage`, never on their own record). Opening or
 * printing anyone else's is audited.
 */
class EmployeeDtrController extends Controller
{
    public function show(Request $request, Employee $employee, DtrSheets $sheets): Response
    {
        $this->authorize('viewDtr', $employee);
        $month = DtrSheets::parseMonth($request->query('month'));
        $this->trail($request, $employee, AuditEvent::DtrViewed, 'Opened', ['month' => $month->format('Y-m')]);

        return Inertia::render('Admin/HR/Employees/Dtr', [
            ...$sheets->forMonth($employee, $month),
            'canManage' => $request->user()->can('manageDtr', $employee),
            'printBase' => url("/admin/hr/employees/{$employee->id}/dtr/print"),
        ]);
    }

    public function print(Request $request, Employee $employee, DtrSheets $sheets): Response
    {
        $this->authorize('viewDtr', $employee);
        $range = $request->validate(DtrSheets::rangeRules($request->query('from')));
        $layout = $request->query('layout') === 'double' ? 'double' : 'single';
        $this->trail($request, $employee, AuditEvent::DtrPrinted, 'Printed', ['from' => $range['from'], 'to' => $range['to'], 'layout' => $layout]);

        return Inertia::render('HR/DtrPrint', [
            ...$sheets->header($employee),
            'sheet' => $sheets->forRange($employee, Carbon::parse($range['from']), Carbon::parse($range['to'])),
            'generated_at' => now()->format('Y-m-d H:i'),
            'layout' => $layout,
        ]);
    }

    /** The same sheet as the print, as an Excel workbook (CS Form 48 layout, no signature image). */
    public function export(Request $request, Employee $employee, DtrSheets $sheets, DtrWorkbook $workbook): HttpResponse
    {
        $this->authorize('viewDtr', $employee);
        $range = $request->validate(DtrSheets::rangeRules($request->query('from')));
        $this->trail($request, $employee, AuditEvent::DtrExported, 'Exported to Excel', ['from' => $range['from'], 'to' => $range['to']]);

        $sheet = $sheets->forRange($employee, Carbon::parse($range['from']), Carbon::parse($range['to']));

        $layout = $request->query('layout') === 'double' ? DtrWorkbook::DOUBLE : DtrWorkbook::SINGLE;

        return DtrDownload::xlsx($workbook->build([['employee' => $employee->user->name, 'sheet' => $sheet]], now()->format('n/j/Y g:i:s A'), $layout, $request->user()->username), "CS Form 48 - {$employee->user->name} - {$sheet['period']}".($layout === DtrWorkbook::DOUBLE ? ' (double)' : ''));
    }

    public function store(Request $request, Employee $employee, DtrAdjustments $adjustments): RedirectResponse
    {
        $this->authorize('manageDtr', $employee);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', 'string', 'in:'.implode(',', DtrAdjustment::KINDS)],
            'time_in' => ['nullable', 'string', 'max:5'],
            'time_out' => ['nullable', 'string', 'max:5'],
            'remark' => ['required', 'string', 'max:255'],
        ]);

        $adjustment = $adjustments->save($employee, Carbon::parse($data['date']), $data['kind'], $data['time_in'] ?? null, $data['time_out'] ?? null, $data['remark'], $request->user());

        $this->audit()->record(AuditEvent::DtrAdjustmentSaved, "Adjusted the DTR of {$employee->user->name} for {$adjustment->date->format('M j, Y')}", $employee, [
            'date' => $adjustment->date->toDateString(),
            'kind' => $adjustment->kind,
            'time_in' => $adjustment->time_in,
            'time_out' => $adjustment->time_out,
            'remark' => $adjustment->remark,
        ]);

        return back()->with('status', "Saved the adjustment for **{$adjustment->date->format('M j')}**.");
    }

    /**
     * Unlocks a sheet the employee generated, so they can correct it and
     * generate it again. Needs a reason; the employee is told, and it is audited.
     */
    public function unlock(Request $request, Employee $employee, DtrSignatures $signatures): RedirectResponse
    {
        $this->authorize('manageDtr', $employee);

        $data = $request->validate([
            ...DtrSheets::rangeRules($request->input('from')),
            'reason' => ['required', 'string', 'max:200'],
        ]);
        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);
        $period = DtrSheets::periodLabel($from, $to);

        $signature = $signatures->unlock($employee, $from, $to, $request->user(), trim($data['reason']));

        $this->audit()->record(AuditEvent::DtrUnlocked, "Unlocked the DTR of {$employee->user->name} for {$period}", $employee, [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'code' => $signature->code,
            'reason' => $signature->unlock_reason,
        ]);

        $employee->user->notify(new HrUpdate(...NotificationTemplates::render('dtr_unlocked', [
            'period' => $period,
            'reason' => rtrim($signature->unlock_reason, '.').'.',
        ]), url: '/my/dtr?month='.$from->format('Y-m')));

        return back()->with('status', "Unlocked **{$employee->user->name}**'s DTR for **{$period}**. They can correct it and generate it again.");
    }

    public function destroy(Employee $employee, DtrAdjustment $adjustment, DtrAdjustments $adjustments): RedirectResponse
    {
        $this->authorize('manageDtr', $employee);
        abort_unless($adjustment->employee_id === $employee->id, 404);

        $adjustments->remove($adjustment);

        $this->audit()->record(AuditEvent::DtrAdjustmentRemoved, "Removed the DTR adjustment of {$employee->user->name} for {$adjustment->date->format('M j, Y')}", $employee, [
            'date' => $adjustment->date->toDateString(),
            'kind' => $adjustment->kind,
            'remark' => $adjustment->remark,
        ]);

        return back()->with('status', 'Adjustment removed.');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function trail(Request $request, Employee $employee, AuditEvent $event, string $verb, array $metadata = []): void
    {
        if ($employee->user_id !== $request->user()->id) {
            $this->audit()->record($event, "{$verb} the DTR of {$employee->user->name}", $employee, $metadata);
        }
    }
}
