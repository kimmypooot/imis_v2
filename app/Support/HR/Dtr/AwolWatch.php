<?php

namespace App\Support\HR\Dtr;

use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * DTR: absence without official leave (AWOL), to flag for HR.
 *
 * An employee who is absent without leave for 30 working days in a row may be
 * dropped from the rolls without prior notice; under 30, a written
 * Return-to-Work Order is served at the last known address and failing to
 * report is a ground for dropping from the rolls (Omnibus Rules on Leave and
 * CSC MC No. 13, July 25, 2007, as taught in LACE, April 2026). Rest days,
 * weekends and holidays neither count nor break a run; a day with leave, a
 * punch, official business or a leave still awaiting a decision ends it.
 *
 * The other half of the rule, substantial absences three times in a semester
 * that show a pattern, takes judgment, so it is left to HR (habitual
 * absenteeism, above, is flagged separately). A flag is a prompt, never a finding.
 */
class AwolWatch
{
    /** Working days in a row before HR is told. */
    public const WATCH_FROM = 5;

    /** Working days in a row after which the employee may be dropped from the rolls. */
    public const DROP_AT = 30;

    /** How many earlier months a run is followed back into. */
    private const MONTHS_BACK = 3;

    public function __construct(private readonly DailyTimeRecord $record = new DailyTimeRecord) {}

    /**
     * The run of unauthorized absences ending at the last working day of the
     * month, if it is long enough to flag.
     *
     * @param  Collection<int, array<string, mixed>>  $days  the month's DTR rows
     * @return ?array{days: int, since: string, level: string, message: string}
     */
    public function evaluate(Employee $employee, Carbon $month, Collection $days): ?array
    {
        $month = $month->copy()->startOfMonth();
        $run = $this->run($days);
        $count = $run['count'];
        $since = $run['since'];

        // A run that reaches the first working day of the month goes on into the month before.
        for ($back = 1; $run['unbroken'] && $back <= self::MONTHS_BACK; $back++) {
            $before = $month->copy()->subMonthsNoOverflow($back);
            $run = $this->run($this->record->build($employee, $before, $before->copy()->endOfMonth()->startOfDay())['days']);
            $count += $run['count'];
            $since = $run['since'] ?? $since;
        }

        if ($count < self::WATCH_FROM || $since === null) {
            return null;
        }

        $date = Carbon::parse($since)->format('F j');

        return $count >= self::DROP_AT
            ? ['days' => $count, 'since' => $since, 'level' => 'drop', 'message' => "Absent without leave for {$count} working days in a row since {$date}: 30 working days or more, so they may be dropped from the rolls without prior notice (CSC MC No. 13, July 25, 2007)."]
            : ['days' => $count, 'since' => $since, 'level' => 'watch', 'message' => "Absent without leave for {$count} working days in a row since {$date}. Under 30 working days: serve a written Return-to-Work Order at their last known address; failing to report is a ground for dropping them from the rolls."];
    }

    /**
     * The unbroken run of absences at the end of these days, newest first.
     *
     * @param  Collection<int, array<string, mixed>>  $days
     * @return array{count: int, since: ?string, unbroken: bool} `unbroken`: the run reaches the start of the days
     */
    private function run(Collection $days): array
    {
        $count = 0;
        $since = null;

        foreach ($days->sortByDesc('date') as $day) {
            // Not working days, and the ones that have not come yet.
            if (in_array($day['status'], ['weekend', 'rest_day', 'holiday', 'upcoming', 'no_schedule'], true)) {
                continue;
            }
            if ($day['status'] !== 'absent' || in_array('leave_pending', $day['flags'] ?? [], true)) {
                return ['count' => $count, 'since' => $since, 'unbroken' => false];
            }

            $count++;
            $since = $day['date'];
        }

        return ['count' => $count, 'since' => $since, 'unbroken' => true];
    }
}
