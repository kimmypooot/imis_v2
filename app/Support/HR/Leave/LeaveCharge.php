<?php

namespace App\Support\HR\Leave;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\HR\Dtr\WorkArrangementCalendar;
use App\Support\HR\Dtr\WorkSchedules;
use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;

/**
 * How many days of credits a leave costs (CSC OM No. 26, s. 2026, IV.1).
 *
 * Leave is recorded in days, but on the 10-hour compressed workweek a day of
 * absence is ten working hours, which the Omnibus Rules table makes 1.25
 * days. So for commutable leave (vacation, sick and forced leave) each day
 * costs the hours of that day's schedule over eight: 1.25 on a 10-hour day,
 * 1 on an 8-hour day (including the 8-hour days of a Friday-holiday week),
 * and half of either for a half day. Leaves under special laws stay one day
 * per day, and so does anything dated before the setting's date. Compensatory
 * Time Off is counted in hours from the start: a day on the 10-hour
 * compressed workweek takes 10 hours (1.25 days of its credits), an 8-hour
 * day 8 hours, on any date.
 */
class LeaveCharge
{
    private const FULL_DAY_MINUTES = 480;

    /** The credit types whose leave is commutable. */
    private const COMMUTABLE = ['VL', 'SL'];

    /** Compensatory Time Off is earned and spent in hours, so a day of it is the hours of that day's work calendar, whatever the date. */
    private const BY_HOURS = 'CTO';

    public function __construct(
        private readonly WorkingDays $workingDays,
        private readonly WorkSchedules $schedules = new WorkSchedules,
        private readonly WorkArrangementCalendar $calendar = new WorkArrangementCalendar,
    ) {}

    /**
     * The credits charged for the working days among the given dates.
     *
     * @param  array<int, string>  $dates  the dates covered, Y-m-d
     */
    public function forDates(Employee $employee, LeaveType $type, array $dates, bool $halfDay = false): float
    {
        $total = 0.0;

        foreach ($dates as $date) {
            $day = Carbon::parse($date)->startOfDay();
            $counted = $this->workingDays->count($day, $day, false, $type->counts_calendar_days, $employee);

            if ($counted > 0) {
                $total += $counted * ($halfDay ? 0.5 : 1.0) * $this->factor($employee, $type, $day);
            }
        }

        return round($total, 3);
    }

    /** What one full day of the leave costs on a date: 1.25, or 1. */
    public function factor(Employee $employee, LeaveType $type, Carbon $day): float
    {
        $from = Settings::get('leave_cww_charge_from');

        $byHours = $type->code === self::BY_HOURS;

        if (! $byHours && (! $this->commutable($type) || $from === null || $from === '' || $day->lt(Carbon::parse((string) $from)->startOfDay()))) {
            return 1.0;
        }

        $assigned = $this->schedules->on($employee, $day);
        $schedule = $this->calendar->scheduleFor($assigned?->loadMissing('fallback'), $this->calendar->arrangementOn($day));

        return $schedule === null ? 1.0 : round($schedule->required_minutes / self::FULL_DAY_MINUTES, 3);
    }

    private function commutable(LeaveType $type): bool
    {
        return $type->requires_balance && in_array($type->creditType()->code, self::COMMUTABLE, true);
    }
}
