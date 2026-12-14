<?php

namespace App\Http\Controllers;

use App\Enums\AuditEvent;
use App\Models\DtrAdjustment;
use App\Support\HR\Dtr\DailyTimeRecord;
use App\Support\HR\Dtr\DtrAdjustments;
use App\Support\HR\Dtr\DtrDownload;
use App\Support\HR\Dtr\DtrEntryVerification;
use App\Support\HR\Dtr\DtrSheets;
use App\Support\HR\Dtr\DtrSignatories;
use App\Support\HR\Dtr\DtrSignatures;
use App\Support\HR\Dtr\DtrWorkbook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR self-service: your own monthly Daily Time Record, read-only, with no
 * permission needed. Corrections come from HRD.
 */
class MyDtrController extends Controller
{
    public function print(Request $request, DtrSheets $sheets): Response
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);

        $range = $request->validate(DtrSheets::rangeRules($request->query('from')));
        // A printed copy is final: the period must have ended, like the Excel export.
        abort_unless(Carbon::parse($range['to'])->startOfDay()->lt(today()), 403, 'Printing opens once the period has ended.');

        return Inertia::render('HR/DtrPrint', [
            ...$sheets->header($employee),
            'sheet' => $sheets->forRange($employee, Carbon::parse($range['from']), Carbon::parse($range['to'])),
            'generated_at' => now()->format('Y-m-d H:i'),
            'layout' => $request->query('layout') === 'double' ? 'double' : 'single',
        ]);
    }

    /** Your own sheet as an Excel workbook: the printed form's layout, with the validation code but not the signature image. */
    public function export(Request $request, DtrSheets $sheets, DtrWorkbook $workbook): HttpResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);

        $range = $request->validate(DtrSheets::rangeRules($request->query('from')));
        // The copy is final: a period still running keeps changing in IMIS, so it opens once the last day has passed.
        abort_unless(Carbon::parse($range['to'])->startOfDay()->lt(today()), 403, 'Export to Excel opens once the period has ended.');

        $sheet = $sheets->forRange($employee, Carbon::parse($range['from']), Carbon::parse($range['to']));

        $layout = $request->query('layout') === 'double' ? DtrWorkbook::DOUBLE : DtrWorkbook::SINGLE;

        return DtrDownload::xlsx($workbook->build([['employee' => $employee->user->name, 'sheet' => $sheet]], now()->format('n/j/Y g:i:s A'), $layout, $request->user()->username), "CS Form 48 - {$employee->user->name} - {$sheet['period']}".($layout === DtrWorkbook::DOUBLE ? ' (double)' : ''));
    }

    /**
     * What the day would count as with the times being typed in (worked
     * hours, late and undertime), worked out by the same rules as the DTR
     * itself. Nothing is saved. Days HRD adjusted keep HRD's result.
     */
    public function preview(Request $request, DailyTimeRecord $record): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);

        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:31'],
            'entries.*.date' => ['required', 'date_format:Y-m-d', 'distinct'],
            'entries.*.time_in' => ['nullable', 'date_format:H:i'],
            'entries.*.time_out' => ['nullable', 'date_format:H:i'],
            'entries.*.hours' => ['nullable', 'numeric', 'gt:0', 'max:24'],
        ]);

        $locked = DtrAdjustment::query()->where('employee_id', $employee->id)->where('entered_by_employee', false)
            ->whereIn('date', array_column($data['entries'], 'date'))->get()->map(fn (DtrAdjustment $row) => $row->date->toDateString());

        $overrides = [];
        foreach ($data['entries'] as $entry) {
            $in = $entry['time_in'] ?? null;
            $out = $entry['time_out'] ?? null;
            $hours = $entry['hours'] ?? null;
            if ($locked->contains($entry['date']) || ($hours !== null && ($in !== null || $out !== null))) {
                continue;
            }
            if ($hours !== null) {
                $overrides[$entry['date']] = new DtrAdjustment(['employee_id' => $employee->id, 'date' => $entry['date'], 'kind' => 'hours', 'worked_minutes' => (int) round((float) $hours * 60), 'remark' => '', 'entered_by_employee' => true]);

                continue;
            }
            if (($in === null && $out === null) || ($in !== null && $out !== null && $out <= $in)) {
                continue;
            }
            $overrides[$entry['date']] = new DtrAdjustment(['employee_id' => $employee->id, 'date' => $entry['date'], 'kind' => 'times', 'time_in' => $in, 'time_out' => $out, 'remark' => '', 'entered_by_employee' => true]);
        }

        $days = [];
        if ($overrides !== []) {
            $dates = array_keys($overrides);
            $built = $record->build($employee, Carbon::parse(min($dates)), Carbon::parse(max($dates)), $overrides)['days']->keyBy('date');
            foreach ($dates as $date) {
                $row = $built[$date];
                $days[$date] = ['minutes' => $row['minutes'], 'late_minutes' => $row['late_minutes'], 'undertime_minutes' => $row['undertime_minutes'], 'status' => $row['status'], 'remark' => $record->remark($row['status'])];
            }
        }

        return response()->json(['days' => $days]);
    }

    /**
     * Your own in and out times for days on your sheet, once you certify
     * they are true and correct. HRD's adjustments stay HRD's; the raw
     * punches are never touched. Every entry is audited with what it
     * replaced, and a sheet you signed shows as changed until you sign again.
     */
    public function adjust(Request $request, DtrAdjustments $adjustments, DtrEntryVerification $verification): RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);

        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:62'],
            'entries.*.date' => ['required', 'date_format:Y-m-d', 'distinct'],
            'entries.*.time_in' => ['nullable', 'string', 'max:5'],
            'entries.*.time_out' => ['nullable', 'string', 'max:5'],
            'entries.*.hours' => ['nullable', 'numeric', 'gt:0', 'max:24'],
            'entries.*.remark' => ['nullable', 'string', 'max:255'],
            'certify' => ['accepted'],
        ], ['certify.accepted' => 'Confirm that what you entered is true and correct.']);

        $before = DtrAdjustment::query()->where('employee_id', $employee->id)->whereIn('date', array_column($data['entries'], 'date'))->get()->keyBy(fn (DtrAdjustment $row) => $row->date->toDateString());
        $result = $adjustments->saveByEmployee($employee, $data['entries'], $request->user());

        $this->audit()->record(AuditEvent::DtrAdjustmentSaved, 'Entered their own DTR times or hours and certified them as true and correct', $employee, [
            'by_employee' => true,
            'entries' => collect($data['entries'])->map(fn (array $entry) => [
                'date' => $entry['date'],
                'time_in' => $entry['time_in'] ?? null,
                'time_out' => $entry['time_out'] ?? null,
                'hours' => $entry['hours'] ?? null,
                'remark' => $entry['remark'] ?? null,
                'replaced' => $before->has($entry['date']) ? ['time_in' => $before[$entry['date']]->time_in, 'time_out' => $before[$entry['date']]->time_out, 'worked_minutes' => $before[$entry['date']]->worked_minutes, 'remark' => $before[$entry['date']]->remark] : null,
            ])->values()->all(),
        ]);

        $count = count($result['saved']);
        if ($count > 0) {
            $verification->tellVerifiers($employee, $count);
        }

        return back()->with('status', trim(
            ($count ? "Saved **{$count}** ".($count === 1 ? 'day' : 'days').' as certified true and correct. ' : '')
            .($result['removed'] ? "Took back **{$result['removed']}** of your entries. " : '')
            .'Generate the DTR once your entries are complete.'
        ));
    }

    /**
     * Generates a finished sheet's validation code and QR, with your saved
     * e-signature on the form if you choose. Needs the employee's certification (a tick box), not a
     * password.
     */
    public function sign(Request $request, DtrSignatures $signatures): RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);

        $data = $request->validate([
            ...DtrSheets::rangeRules($request->input('from')),
            'certify' => ['accepted'],
            'use_signature' => ['boolean'],
        ], ['certify.accepted' => 'Tick the box to certify your DTR.']);

        $signature = $signatures->sign($employee, $request->user(), Carbon::parse($data['from']), Carbon::parse($data['to']), $request->boolean('use_signature', true));

        $this->audit()->record(AuditEvent::DtrSigned, 'Signed their DTR for '.$signature->period_from->format('M j').' to '.$signature->period_to->format('M j, Y'), $employee, [
            'from' => $signature->period_from->toDateString(),
            'to' => $signature->period_to->toDateString(),
            'code' => $signature->code,
        ]);

        return back()->with('status', $signature->signature_path ? 'Your DTR is generated. The printed form carries your signature and a code to validate it.' : 'Your DTR is generated. The printed form carries a code to validate it, without your e-signature.');
    }

    /**
     * Picks who verifies one of your sheets (printed under "Office Head
     * Name/Signature"), or goes back to the office's head with no choice.
     * Changing it after you signed makes that signing stale: sign again.
     */
    public function signatory(Request $request, DtrSheets $sheets, DtrSignatories $signatories): RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 404);

        $data = $request->validate([
            ...DtrSheets::rangeRules($request->input('from')),
            'signatory_id' => ['nullable', 'integer'],
        ]);
        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to']);

        // One real sheet only: not a range across a reassignment.
        $sheets->forRange($employee, $from, $to);

        if (DtrSignatures::generatedCovering($employee, $from)) {
            throw ValidationException::withMessages(['signatory_id' => 'This DTR is already generated, so who verifies it cannot be changed. Contact HRD.']);
        }

        $result = $signatories->choose($employee, $from, $to, isset($data['signatory_id']) ? (int) $data['signatory_id'] : null);
        $period = DtrSheets::periodLabel($from, $to);

        $this->audit()->record(
            AuditEvent::DtrSignatoryChosen,
            $result['to'] ? "Chose {$result['to']->name} to verify their DTR for {$period}" : "Went back to the office head to verify their DTR for {$period}",
            $employee,
            ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'previous' => $result['from']?->name, 'signatory' => $result['to']?->name],
        );

        return back()->with('status', ($result['to'] ? "**{$result['to']->name}** will verify your DTR for **{$period}**." : "The office head will verify your DTR for **{$period}**.")
            .' If you had already signed this sheet, sign it again.');
    }

    public function show(Request $request, DtrSheets $sheets, DtrSignatories $signatories): Response
    {
        // Opens on last month: this month's DTR isn't generated until it ends.
        $month = DtrSheets::parseMonth($request->query('month'), now()->startOfMonth()->subMonth());
        $employee = $request->user()->employee;

        return Inertia::render('Portal/MyDtr', $employee
            ? [...$sheets->forMonth($employee, $month), 'signatoryOptions' => $signatories->options($employee), 'earliestEntry' => DtrAdjustments::earliestEntry()->toDateString(), 'chargedMonths' => collect([DtrAdjustments::earliestEntry(), DtrAdjustments::earliestEntry()->addMonth(), today()])->filter(fn (Carbon $date) => DtrAdjustments::monthCharged($employee, $date))->map(fn (Carbon $date) => $date->format('Y-m'))->unique()->values()->all(), 'hasRecord' => true, 'esignatureAllowed' => DtrSignatures::eSignatureAllowed(), 'hasSignature' => DtrSignatures::eSignatureAllowed() && $request->user()->signature_path !== null]
            : ['employee' => null, 'month' => $month->format('Y-m'), 'label' => $month->format('F Y'), 'sheets' => [], 'hasRecord' => false]);
    }
}
