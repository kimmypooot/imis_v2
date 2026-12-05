<?php

namespace App\Support\HR\Dtr;

use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * DTR: habitual tardiness and habitual absenteeism, to flag for HR.
 *
 * - Tardiness (CSC MC No. 23, s. 1998): late 10 times or more a month for
 *   at least two months in a semester, or two consecutive months in a year.
 * - Absenteeism (same circular): unauthorized absences beyond the 2.5 days
 *   of leave credits earned a month, for at least three months in a semester
 *   or three consecutive months in a year.
 * - Undertime (CSC MC No. 16, s. 2010): undertime, however short, 10 times a
 *   month for at least two months in a semester or two consecutive months in a
 *   year. A half-day absence counts toward it (MC No. 17, s. 2010): a morning
 *   absence is tardiness, an afternoon absence is undertime, and the DTR
 *   already records each that way.
 *
 * Counted from the punches and from entered days that someone verified;
 * a day the employee entered that nobody verified yet is left out.
 * A flag is a prompt for HR to look, never a finding.
 */
class HabitualAttendance
{
    public const LATES_A_MONTH = 10;

    public const UNDERTIMES_A_MONTH = 10;

    public const ABSENCE_ALLOWANCE = 2.5;

    /** @var array<string, array{lates: int, undertimes: int, absences: float, unverified: int}> */
    private array $months = [];

    /**
     * The people whose earlier months are worked out together, a month at
     * a time, when one of them needs it (see evaluateMany()).
     *
     * @var Collection<int, Employee>
     */
    private Collection $group;

    public function __construct(private readonly DailyTimeRecord $record = new DailyTimeRecord)
    {
        $this->group = collect();
    }

    /**
     * evaluate() for many people at once. Only those whose month already
     * qualifies need their earlier months, and those are built together,
     * a month at a time, rather than one person at a time.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, Collection<int, array<string, mixed>>>  $daysById  each person's rows for the month, by employee id
     * @return array<int, array{tardiness: ?string, undertime: ?string, absenteeism: ?string, unverified: int}> by employee id
     */
    public function evaluateMany(Collection $employees, Carbon $month, array $daysById): array
    {
        $month = $month->copy()->startOfMonth();
        $this->group = $employees->filter(function (Employee $employee) use ($month, $daysById) {
            $figures = $this->months[$this->key($employee, $month)] = $this->figures($daysById[$employee->id]);

            return $figures['lates'] >= self::LATES_A_MONTH || $figures['undertimes'] >= self::UNDERTIMES_A_MONTH || $figures['absences'] > self::ABSENCE_ALLOWANCE;
        })->keyBy('id');

        try {
            return $employees->mapWithKeys(fn (Employee $employee) => [$employee->id => $this->evaluate($employee, $month, $daysById[$employee->id])])->all();
        } finally {
            $this->group = collect();
        }
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $days  a month's DTR rows
     * @return array{lates: int, undertimes: int, absences: float, unverified: int}
     */
    public function figures(Collection $days): array
    {
        $counted = $days->reject(fn (array $day) => ($day['adjustment']['by_employee'] ?? false) && ! ($day['adjustment']['verified'] ?? false));

        return [
            'lates' => $counted->where('late_minutes', '>', 0)->count(),
            'undertimes' => $counted->where('undertime_minutes', '>', 0)->count(),
            'absences' => $counted->where('status', 'absent')->count() + 0.5 * $counted->where('absent_minutes', '>', 0)->count(),
            'unverified' => $days->count() - $counted->count(),
        ];
    }

    /**
     * @param  ?Collection<int, array<string, mixed>>  $currentDays  the month's rows, when the caller already built them
     * @return array{tardiness: ?string, undertime: ?string, absenteeism: ?string, unverified: int}
     */
    public function evaluate(Employee $employee, Carbon $month, ?Collection $currentDays = null): array
    {
        $month = $month->copy()->startOfMonth();
        $current = $this->figures($currentDays ?? $this->record->build($employee, $month, $month->copy()->endOfMonth()->startOfDay())['days']);
        $this->months[$this->key($employee, $month)] = $current;

        $late = fn (array $figures) => $figures['lates'] >= self::LATES_A_MONTH;
        $undertime = fn (array $figures) => $figures['undertimes'] >= self::UNDERTIMES_A_MONTH;
        $absent = fn (array $figures) => $figures['absences'] > self::ABSENCE_ALLOWANCE;

        return [
            'tardiness' => $late($current) ? $this->flag($employee, $month, 2, $late, 'Late '.self::LATES_A_MONTH.' times or more in') : null,
            'undertime' => $undertime($current) ? $this->flag($employee, $month, 2, $undertime, 'Undertime '.self::UNDERTIMES_A_MONTH.' times or more in') : null,
            'absenteeism' => $absent($current) ? $this->flag($employee, $month, 3, $absent, 'Unauthorized absences beyond 2.5 days in') : null,
            'unverified' => $current['unverified'],
        ];
    }

    /**
     * The months of the semester that qualify, or the run of consecutive
     * months in the year ending at this one, when there are enough of them.
     *
     * @param  callable(array{lates: int, undertimes: int, absences: float, unverified: int}): bool  $qualifies
     */
    private function flag(Employee $employee, Carbon $month, int $needed, callable $qualifies, string $phrase): ?string
    {
        $semesterStart = Carbon::create($month->year, $month->month <= 6 ? 1 : 7, 1);

        $inSemester = [];
        for ($cursor = $semesterStart->copy(); $cursor->lte($month); $cursor->addMonth()) {
            if ($qualifies($this->figuresOf($employee, $cursor))) {
                $inSemester[] = $cursor->format('F');
            }
        }
        if (count($inSemester) >= $needed) {
            return $phrase.' '.implode(', ', $inSemester).' (in a semester)';
        }

        $run = [$month->format('F')];
        for ($cursor = $month->copy()->subMonthNoOverflow(); $cursor->year === $month->year && count($run) < $needed; $cursor->subMonthNoOverflow()) {
            if (! $qualifies($this->figuresOf($employee, $cursor))) {
                break;
            }
            array_unshift($run, $cursor->format('F'));
        }

        return count($run) >= $needed ? $phrase.' '.implode(', ', $run).' (consecutive months)' : null;
    }

    /** @return array{lates: int, undertimes: int, absences: float, unverified: int} */
    private function figuresOf(Employee $employee, Carbon $month): array
    {
        $key = $this->key($employee, $month);

        if (! isset($this->months[$key]) && $this->group->has($employee->id)) {
            $missing = $this->group->reject(fn (Employee $other) => isset($this->months[$this->key($other, $month)]));
            $built = $this->record->buildMany($missing, $month->copy()->startOfMonth(), $month->copy()->endOfMonth()->startOfDay());
            foreach ($missing as $other) {
                $this->months[$this->key($other, $month)] = $this->figures($built[$other->id]['days']);
            }
        }

        return $this->months[$key] ??= $this->figures(
            $this->record->build($employee, $month->copy()->startOfMonth(), $month->copy()->endOfMonth()->startOfDay())['days'],
        );
    }

    private function key(Employee $employee, Carbon $month): string
    {
        return $employee->id.'|'.$month->format('Y-m');
    }
}
