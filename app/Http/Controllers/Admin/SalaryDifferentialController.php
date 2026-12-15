<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Support\HR\Payroll\SalaryDifferentials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR-8: a salary differential payroll: what a promotion or step increase
 * that took effect before it was paid adds to the months already paid. HRD
 * choose the employees and the months; the amounts are worked out from the
 * finalized payrolls and the plantilla, and the draft goes to Accounting
 * like the monthly payroll. Never your own pay.
 */
class SalaryDifferentialController extends Controller
{
    public function create(Request $request, SalaryDifferentials $differentials): Response
    {
        $this->authorize('manage', PayrollRun::class);

        $latest = PayrollRun::query()->where('kind', 'regular')->where('status', 'finalized')->orderByDesc('year')->orderByDesc('month')->first();

        return Inertia::render('Admin/HR/Payroll/SalaryDifferential', [
            'employees' => Employee::query()->with('user:id,name')->whereNull('separation_date')
                ->whereHas('user', fn ($query) => $query->where('status', 'active'))->get()
                ->sortBy(fn (Employee $employee) => $employee->user->name, SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn (Employee $employee) => ['value' => $employee->id, 'label' => $employee->user->name])->values(),
            'promotions' => $differentials->promotions(),
            'releaseMonth' => today()->format('Y-m'),
            'lastPaidMonth' => $latest?->month()->format('Y-m'),
        ]);
    }

    public function store(Request $request, SalaryDifferentials $differentials): RedirectResponse
    {
        $this->authorize('manage', PayrollRun::class);
        $data = $request->validate($differentials->rules(), [], [
            'rows' => 'employees',
            'rows.*.employee_id' => 'employee',
            'rows.*.from' => 'from month',
            'rows.*.to' => 'to month',
            'release_month' => 'release month',
        ]);

        $run = $differentials->create($data['release_month'], $data['remarks'] ?? null, $data['rows'], $request->user());
        $this->audit()->record(AuditEvent::PayrollCreated, "Created the {$run->label}", $run, ['entries' => $run->entries()->count(), 'kind' => 'differential']);

        return to_route('admin.hr.payroll.show', $run)->with('status', "Draft **{$run->period}** payroll created for **{$run->entries()->count()}** employee(s). Review it, then submit it to Accounting.");
    }
}
