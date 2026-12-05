<?php

namespace App\Support\HR;

use App\Enums\LeaveApplicationStatus;
use App\Models\Employee;
use App\Models\LeaveApplication;
use Illuminate\Support\Carbon;

/**
 * Length of service in the CSC, for loyalty awards: 10 years, then every 5
 * (CSC). Only service in the CSC counts, so it runs from the date someone
 * joined the CSC — set for those who came from another agency — else from
 * their original appointment date (government service began here).
 */
class LoyaltyAwards
{
    public const FIRST_AWARD_YEARS = 10;

    public const AWARD_EVERY_YEARS = 5;

    /** When their CSC service began, if known. */
    public function start(Employee $employee): ?Carbon
    {
        return $employee->csc_entry_date ?? $employee->original_appointment_date;
    }

    /**
     * Years and months in the CSC (to separation, for those who left), the
     * last award earned and the next one due.
     *
     * @return ?array{since: string, from_other_agency: bool, years: int, months: int, label: string, last_award: ?int, next_award: ?int, next_award_date: ?string, award_this_year: ?int}
     */
    public function summary(Employee $employee, ?Carbon $today = null): ?array
    {
        $start = $this->start($employee);
        if ($start === null) {
            return null;
        }

        $today ??= today();
        $separated = $employee->separation_date !== null && $employee->separation_date->lte($today);
        $until = $separated ? $employee->separation_date : $today;
        $months = $start->lte($until) ? (int) $start->diffInMonths($until) : 0;
        $years = intdiv($months, 12);

        $last = $years >= self::FIRST_AWARD_YEARS
            ? self::FIRST_AWARD_YEARS + intdiv($years - self::FIRST_AWARD_YEARS, self::AWARD_EVERY_YEARS) * self::AWARD_EVERY_YEARS
            : null;
        $next = $separated ? null : ($last === null ? self::FIRST_AWARD_YEARS : $last + self::AWARD_EVERY_YEARS);
        $completesThisYear = $today->year - $start->year;

        return [
            'since' => $start->toDateString(),
            'from_other_agency' => $employee->csc_entry_date !== null && $employee->original_appointment_date !== null
                && $employee->csc_entry_date->gt($employee->original_appointment_date),
            'years' => $years,
            'months' => $months % 12,
            'label' => $this->label($years, $months % 12),
            'last_award' => $last,
            'next_award' => $next,
            'next_award_date' => $next !== null ? $start->copy()->addYearsNoOverflow($next)->toDateString() : null,
            // A milestone completed in this calendar year (the dashboard's list).
            'award_this_year' => ! $separated && $this->isMilestone($completesThisYear) ? $completesThisYear : null,
        ];
    }

    /**
     * Leave without pay toward the award they reach this year, or the next. Service stays continuous for the
     * 10-year award with no more than 50 days of authorized LWOP in those 10
     * years, and for a 5-year milestone with no more than 25 days in those 5
     * (Omnibus Rules on Leave, as taught in LACE, April 2026). Counts the
     * approved leave without pay filed here and the LWOP on the service record
     * entries, up to today. Null when there is no start date or they separated.
     *
     * @return ?array{award: int, period_years: int, from: string, to: string, days: float, limit: int, within: bool}
     */
    public function lwop(Employee $employee, ?Carbon $today = null): ?array
    {
        $start = $this->start($employee);
        $today ??= today();
        if ($start === null || ($employee->separation_date !== null && $employee->separation_date->lte($today))) {
            return null;
        }

        // The award they reach this calendar year, else the next one.
        $years = intdiv((int) $start->diffInMonths($today), 12);
        $thisYear = $today->year - $start->year;
        $award = $this->isMilestone($thisYear)
            ? $thisYear
            : ($years >= self::FIRST_AWARD_YEARS
                ? self::FIRST_AWARD_YEARS + (intdiv($years - self::FIRST_AWARD_YEARS, self::AWARD_EVERY_YEARS) + 1) * self::AWARD_EVERY_YEARS
                : self::FIRST_AWARD_YEARS);
        $period = $award === self::FIRST_AWARD_YEARS ? self::FIRST_AWARD_YEARS : self::AWARD_EVERY_YEARS;
        $from = $start->copy()->addYearsNoOverflow($award - $period)->startOfDay();
        $to = $start->copy()->addYearsNoOverflow($award)->startOfDay();
        $limit = $period === self::FIRST_AWARD_YEARS ? 50 : 25;

        $filed = (float) LeaveApplication::query()
            ->where('employee_id', $employee->id)
            ->where('status', LeaveApplicationStatus::Approved)
            ->whereHas('leaveType', fn ($query) => $query->where('code', 'LWOP'))
            ->whereDate('date_from', '>=', $from)->whereDate('date_from', '<=', $to->lt($today) ? $to : $today)
            ->sum('days');
        $recorded = (float) $employee->serviceRecordEntries()->whereDate('date_from', '>=', $from)->whereDate('date_from', '<=', $to)->sum('leave_without_pay');
        $days = round($filed + $recorded, 3);

        return ['award' => $award, 'period_years' => $period, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => $days, 'limit' => $limit, 'within' => $days <= $limit];
    }

    public function isMilestone(int $years): bool
    {
        return $years >= self::FIRST_AWARD_YEARS && ($years - self::FIRST_AWARD_YEARS) % self::AWARD_EVERY_YEARS === 0;
    }

    private function label(int $years, int $months): string
    {
        $parts = array_filter([
            $years ? $years.' '.($years === 1 ? 'yr' : 'yrs') : null,
            $months ? $months.' '.($months === 1 ? 'mo' : 'mos') : null,
        ]);

        return $parts ? implode(' ', $parts) : 'Under a month';
    }
}
