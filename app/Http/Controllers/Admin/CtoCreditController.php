<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\CtoCertificate;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\HR\Leave\CtoCertificates;
use App\Support\HR\PositionTitles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compensatory Time Off, all in one place: HRD encode the hours of many
 * signed certificates at once (one issue and validity date for the batch,
 * then a row per person) and see every certificate on file. One person's
 * certificates, with voiding, are on their leave page.
 */
class CtoCreditController extends Controller
{
    public function index(CtoCertificates $certificates): Response
    {
        $this->authorize('viewAny', LeaveType::class);

        $employees = Employee::query()->withActiveAccount()->with('user.organizationalUnit')->whereNull('separation_date')->get()
            ->sortBy(fn (Employee $employee) => $employee->user->name, SORT_NATURAL | SORT_FLAG_CASE)->values();

        $withCertificates = Employee::query()->with('user.organizationalUnit')
            ->whereIn('id', CtoCertificate::query()->select('employee_id'))->get();

        return Inertia::render('Admin/HR/Leave/Cto', [
            'employees' => $employees->map(fn (Employee $employee) => [
                'value' => $employee->id,
                'label' => $employee->user->name,
                'description' => collect([PositionTitles::withoutFormer($employee->user->position), $employee->user->organizationalUnit?->short_name])->filter()->implode(' · '),
            ]),
            'certificates' => $withCertificates->flatMap(fn (Employee $employee) => collect($certificates->rows($employee))->map(fn (array $row) => [
                ...$row,
                'employee_id' => $employee->id,
                'name' => $employee->user->name,
                'photo_url' => $employee->user->profile_photo_url,
                'office' => $employee->user->organizationalUnit?->short_name ?: $employee->user->organizationalUnit?->name,
            ]))->sortByDesc('issued_on')->values(),
            'canManage' => request()->user()->can('manage', LeaveType::class),
        ]);
    }

    public function store(Request $request, CtoCertificates $certificates): RedirectResponse
    {
        $this->authorize('manage', LeaveType::class);

        $data = $request->validate([
            'issued_on' => ['required', 'date', 'after:1990-01-01'],
            'valid_until' => ['required', 'date', 'after_or_equal:issued_on'],
            'rows' => ['required', 'array', 'min:1', 'max:300'],
            'rows.*.employee_id' => ['required', 'integer', 'distinct', 'exists:employees,id'],
            'rows.*.hours' => ['required', 'integer', 'between:0,999'],
            'rows.*.minutes' => ['required', 'integer', 'between:0,59'],
            'rows.*.remarks' => ['nullable', 'string', 'max:500'],
        ], [
            'rows.*.employee_id.distinct' => 'This person is on the list twice.',
            'rows.*.employee_id.required' => 'Choose the employee.',
        ], ['issued_on' => 'date issued', 'valid_until' => 'valid until']);

        foreach ($data['rows'] as $index => $row) {
            if ((int) $row['hours'] * 60 + (int) $row['minutes'] <= 0) {
                return back()->withErrors(["rows.{$index}.hours" => 'Enter the hours or minutes.'])->withInput();
            }
        }

        $minutes = 0;
        DB::transaction(function () use ($data, $certificates, $request, &$minutes) {
            foreach ($data['rows'] as $row) {
                $certificate = $certificates->record(Employee::query()->findOrFail($row['employee_id']), [
                    'hours' => $row['hours'], 'minutes' => $row['minutes'], 'issued_on' => $data['issued_on'],
                    'valid_until' => $data['valid_until'], 'remarks' => $row['remarks'] ?? null,
                ], $request->user());
                $minutes += $certificate->minutes;
            }
        });

        $this->audit()->record(AuditEvent::LeaveCreditPosted, 'Credited compensatory time off to '.count($data['rows']).' employees', null, [
            'people' => count($data['rows']), 'minutes' => $minutes, 'issued_on' => $data['issued_on'], 'valid_until' => $data['valid_until'],
        ]);

        return back()->with('status', '**'.count($data['rows']).'** '.str('certificate')->plural(count($data['rows'])).' credited.');
    }
}
