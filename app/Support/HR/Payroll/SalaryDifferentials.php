<?php

namespace App\Support\HR\Payroll;

use App\Enums\PayrollRunStatus;
use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\PlantillaAppointment;
use App\Models\User;
use App\Support\HR\Plantilla\SalarySchedules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A salary differential: what a promotion or step increase that took effect
 * before it was paid adds to the months already paid at the old rate. For each
 * month, the basic salary due (from the plantilla as it now stands) less the
 * basic paid in the finalized payroll; the percent deductions (GSIS, PhilHealth)
 * change with it, while PERA, which was given in full each month, and loans
 * stay as paid. It is paid in a payroll of its own, which goes through
 * Accounting for withholding tax like the monthly one.
 */
class SalaryDifferentials
{
    /** The most months one differential may cover. */
    public const MAX_MONTHS = 36;

    public function __construct(private readonly Payrolls $payrolls, private readonly SalarySchedules $schedules) {}

    /**
     * Who was promoted (or stepped up) in the last three years, by employee id,
     * and on what date: the latest plantilla period that pays more than the one
     * before it. The differential starts in that month, and the days from the
     * date on are paid at the new rate.
     *
     * @return array<int, array{date: string, month: string}>
     */
    public function promotions(): array
    {
        $since = today()->subYears(3)->startOfMonth();

        return PlantillaAppointment::query()->with('item')->whereNotNull('date_from')
            ->whereIn('employee_id', PlantillaAppointment::query()->whereDate('date_from', '>=', $since)->select('employee_id'))
            ->orderBy('date_from')->get()->groupBy('employee_id')
            ->map(function ($periods) use ($since) {
                $last = $periods->last();
                $before = $periods->count() > 1 ? $periods[$periods->count() - 2] : null;
                if (! $before || $last->date_from->lt($since)) {
                    return null;
                }
                $new = $this->schedules->salaryOf($last, $last->date_from);
                $old = $this->schedules->salaryOf($before, $last->date_from);

                return $new !== null && $old !== null && $new > $old
                    ? ['date' => $last->date_from->toDateString(), 'month' => $last->date_from->format('Y-m')]
                    : null;
            })->filter()->all();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'release_month' => ['required', 'date_format:Y-m'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'rows' => ['required', 'array', 'min:1', 'max:50'],
            'rows.*.employee_id' => ['required', 'integer', 'distinct', 'exists:employees,id'],
            'rows.*.from' => ['required', 'date_format:Y-m'],
            'rows.*.to' => ['required', 'date_format:Y-m', 'after_or_equal:rows.*.from'],
        ];
    }

    /**
     * Month by month: paid, due, and what the deductions change by.
     *
     * @return array{months: list<array<string, mixed>>, basic: float, deductions: list<array{component_id: int, label: string, amount: float}>}
     */
    public function compute(Employee $employee, Carbon $from, Carbon $to): array
    {
        $employee->loadMissing('user');
        if ($from->gt($to) || $from->diffInMonths($to) >= self::MAX_MONTHS) {
            throw ValidationException::withMessages(['rows' => 'A salary differential covers at most '.self::MAX_MONTHS.' months, from the first to the last.']);
        }

        $already = $this->coveredMonths($employee);
        $months = [];
        $deductions = [];

        for ($month = $from->copy()->startOfMonth(); $month->lte($to); $month->addMonthNoOverflow()) {
            $key = $month->format('Y-m');
            $paid = PayrollEntry::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)
                ->whereHas('run', fn ($query) => $query->where('kind', 'regular')->where('status', PayrollRunStatus::Finalized)->where('year', $month->year)->where('month', $month->month))
                ->value('basic_salary');
            if ($paid === null) {
                throw ValidationException::withMessages(['rows' => "{$employee->user->name} has no finalized payroll for {$month->format('F Y')} to compare with."]);
            }
            if (in_array($key, $already, true)) {
                throw ValidationException::withMessages(['rows' => "{$month->format('F Y')} is already in a salary differential for {$employee->user->name}."]);
            }

            $due = $this->payrolls->periodFor($employee, $month)?->getAttribute('basic_for_month');
            if ($due === null) {
                throw ValidationException::withMessages(['rows' => "{$employee->user->name} has no priced plantilla period for {$month->format('F Y')}."]);
            }

            $difference = max(0.0, round((float) $due - (float) $paid, 2));
            $shifts = $difference > 0 ? $this->payrolls->contributionShifts($employee, (float) $paid, (float) $due, $month) : [];
            foreach ($shifts as $shift) {
                $deductions[$shift['component_id']] = [
                    'component_id' => $shift['component_id'],
                    'label' => $shift['label'],
                    'amount' => round(($deductions[$shift['component_id']]['amount'] ?? 0) + $shift['amount'], 2),
                ];
            }

            $months[] = [
                'month' => $key,
                'paid' => (float) $paid,
                'due' => round((float) $due, 2),
                'difference' => $difference,
                'deductions' => $shifts,
            ];
        }

        return [
            'months' => $months,
            'basic' => round(array_sum(array_column($months, 'difference')), 2),
            'deductions' => array_values($deductions),
        ];
    }

    /**
     * Makes a draft differential payroll, released with the given month's, and
     * one entry for each employee.
     *
     * @param  array<int, array{employee_id: int, from: string, to: string}>  $rows
     */
    public function create(string $releaseMonth, ?string $remarks, array $rows, User $actor): PayrollRun
    {
        $release = Carbon::createFromFormat('!Y-m', $releaseMonth)->startOfMonth();

        return DB::transaction(function () use ($release, $remarks, $rows, $actor) {
            $run = PayrollRun::query()->create([
                'year' => $release->year,
                'month' => $release->month,
                'kind' => 'differential',
                'sequence' => (int) PayrollRun::query()->where('kind', 'differential')->where('year', $release->year)->where('month', $release->month)->max('sequence') + 1,
                'status' => PayrollRunStatus::Draft,
                'release_on' => $release->copy()->endOfMonth()->startOfDay(),
                'created_by' => $actor->id,
                'remarks' => $remarks,
            ]);

            foreach ($rows as $row) {
                $employee = Employee::query()->with('user')->findOrFail($row['employee_id']);
                if ($employee->user_id === $actor->id) {
                    throw ValidationException::withMessages(['rows' => 'You cannot make your own salary differential.']);
                }

                $from = Carbon::createFromFormat('!Y-m', $row['from'])->startOfMonth();
                $to = Carbon::createFromFormat('!Y-m', $row['to'])->startOfMonth();
                $result = $this->compute($employee, $from, $to);
                if ($result['basic'] <= 0) {
                    throw ValidationException::withMessages(['rows' => "{$employee->user->name} has no salary differential for these months: the pay due is no more than what was paid."]);
                }

                // The item and grade now held, as the last month of the differential has it.
                $period = $this->payrolls->periodFor($employee, $to);
                $entry = $run->entries()->create([
                    'employee_id' => $employee->id,
                    'name' => $employee->user->name,
                    'position' => $period?->item->position_title,
                    'item_number' => $period?->item->item_number,
                    'salary_grade' => $period?->item->salary_grade,
                    'step' => $period?->step,
                    'office' => $period?->item->organizationalUnit?->short_name ?? $period?->item->organizationalUnit?->name,
                    'basic_salary' => $result['basic'],
                    'differential' => ['from' => $from->format('Y-m'), 'to' => $to->format('Y-m'), 'months' => $result['months']],
                ]);

                foreach ($result['deductions'] as $order => $deduction) {
                    $entry->lines()->create([
                        'kind' => 'deduction',
                        'pay_component_id' => $deduction['component_id'],
                        'label' => $deduction['label'].' (differential)',
                        'amount' => $deduction['amount'],
                        'sort_order' => $order,
                    ]);
                }

                $this->payrolls->total($entry);
            }

            return $run;
        });
    }

    /**
     * The months an employee already has in a salary differential (not cancelled).
     *
     * @return list<string>
     */
    private function coveredMonths(Employee $employee): array
    {
        return PayrollEntry::query()->whereNull('cancelled_at')->whereNotNull('differential')->where('employee_id', $employee->id)->get()
            ->flatMap(fn (PayrollEntry $entry) => array_column($entry->differential['months'] ?? [], 'month'))->all();
    }
}
