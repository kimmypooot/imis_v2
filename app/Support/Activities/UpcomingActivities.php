<?php

namespace App\Support\Activities;

use App\Enums\ActivityStatus;
use App\Models\Activity;
use App\Models\Holiday;
use App\Models\User;
use App\Support\HR\Leave\HolidayCalendar;
use App\Support\HR\Leave\LeaveCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The dashboard's Calendar of Activities section: what's coming up in the
 * region over the next 7 days (today and the six after, in the app's
 * timezone), with day-off holidays inline, and a month for the mini
 * calendar (the days that have activities, and its day-off holidays).
 * Cancelled activities are listed, struck through, but not counted.
 * The person's own leave (approved or still open) shows in both. The month also
 * marks colleagues in their division on approved leave: names only (RA 10173).
 */
class UpcomingActivities
{
    /** How many entries the list shows. */
    public const LIMIT = 6;

    /** Today and the six days after. */
    public const DAYS = 7;

    /** The office whose holidays are shown: the person the list is for. */
    private ?int $unitId = null;

    public function __construct(private readonly HolidayCalendar $holidays, private readonly LeaveCalendar $leaveCalendar) {}

    /**
     * @param  string|null  $month  The mini calendar's month (`YYYY-MM`); this month when missing or invalid.
     * @return array{today: string, items: array<int, array<string, mixed>>, month: array{month: string, current: bool, days: array<int, string>, holidays: array<int, array{date: string, name: string}>, leave: array<int, array{date: string, name: string}>, colleagues: array<int, array{date: string, name: string}>}, count: int}
     */
    public function for(User $user, ?Carbon $now = null, ?string $month = null): array
    {
        $this->unitId = $user->organizational_unit_id ? (int) $user->organizational_unit_id : null;
        $today = $this->today($now);
        $last = $today->copy()->addDays(self::DAYS - 1);

        $activities = Activity::query()
            ->with(['office', 'moves'])
            ->between($today, $last)
            ->orderBy('starts_on')->orderBy('starts_at')->orderBy('id')
            ->get();

        $entries = $activities
            ->map(fn (Activity $activity) => $this->activityItem($activity, $user, $today))
            ->concat($this->dayOffHolidays($today, $last)->map(fn (Holiday $holiday) => $this->holidayItem($holiday, $today)))
            ->concat($this->ownLeaveItems($user, $today, $last))
            // By day; holidays head their day, then own leave, then activities by time.
            ->sortBy(fn (array $item) => [$item['date'], ['holiday' => 0, 'leave' => 1, 'activity' => 2][$item['type']], $item['sort']])
            ->take(self::LIMIT)
            ->map(fn (array $item) => collect($item)->except('sort')->all())
            ->values()
            ->all();

        return [
            'today' => $today->toDateString(),
            'items' => $entries,
            'month' => $this->month($user, $this->parseMonth($month) ?? $today->copy()->startOfMonth(), $today),
            'count' => $activities->where('status', '!=', ActivityStatus::Cancelled)->count(),
        ];
    }

    /**
     * Non-cancelled activities in the next 7 days, for the At a glance tile.
     */
    public function count(?Carbon $now = null): int
    {
        $today = $this->today($now);

        return Activity::query()->between($today, $today->copy()->addDays(self::DAYS - 1))->notCancelled()->count();
    }

    private function today(?Carbon $now): Carbon
    {
        return ($now ?? now())->copy()->timezone(config('app.timezone'))->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    private function activityItem(Activity $activity, User $user, Carbon $today): array
    {
        // A multi-day activity that began before today shows under today.
        $date = $activity->starts_on->lt($today) ? $today : $activity->starts_on;
        $movedFrom = $activity->moves->first()?->from_starts_on;

        $tags = [];
        if ($user->organizational_unit_id !== null && $activity->organizational_unit_id === $user->organizational_unit_id) {
            $tags[] = ['key' => 'mine', 'label' => 'Your office'];
        }
        if ($movedFrom) {
            $tags[] = ['key' => 'moved_from', 'label' => 'Moved from '.$movedFrom->format('j M')];
        }
        if ($activity->status === ActivityStatus::Cancelled) {
            $tags[] = ['key' => 'cancelled', 'label' => 'Cancelled'];
        }

        return [
            'key' => 'activity-'.$activity->id,
            'type' => 'activity',
            'id' => $activity->id,
            'date' => $date->toDateString(),
            'today' => $date->isSameDay($today),
            'title' => $activity->title,
            'time' => MonthSheet::timeText($activity),
            'mode' => $activity->mode?->label(),
            'venue' => $activity->venue,
            'responsible' => filled($activity->responsible) ? $activity->responsible : $activity->office?->short_name,
            'participants' => $activity->participants,
            'tags' => $tags,
            'href' => '/activities?'.http_build_query(['month' => $date->format('Y-m'), 'day' => $date->toDateString(), 'activity' => $activity->id]),
            'sort' => (string) $activity->starts_at.'|'.str_pad((string) $activity->id, 10, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function holidayItem(Holiday $holiday, Carbon $today): array
    {
        return [
            'key' => 'holiday-'.$holiday->date->toDateString().'-'.$holiday->name,
            'type' => 'holiday',
            'id' => null,
            'date' => $holiday->date->toDateString(),
            'today' => $holiday->date->isSameDay($today),
            'title' => $holiday->name,
            'time' => null,
            'mode' => null,
            'venue' => null,
            'responsible' => null,
            'participants' => null,
            'tags' => [],
            'kind' => $holiday->type->label(),
            'href' => '/activities?'.http_build_query(['month' => $holiday->date->format('Y-m'), 'day' => $holiday->date->toDateString()]),
            'sort' => $holiday->name,
        ];
    }

    /**
     * The mini calendar: the days with (non-cancelled) activities and the
     * day-off holidays.
     *
     * @return array{month: string, current: bool, days: array<int, string>, holidays: array<int, array{date: string, name: string}>, leave: array<int, array{date: string, name: string}>, colleagues: array<int, array{date: string, name: string}>}
     */
    private function month(User $user, Carbon $first, Carbon $today): array
    {
        $last = $first->copy()->endOfMonth()->startOfDay();

        $days = Activity::query()->between($first, $last)->notCancelled()
            ->get(['starts_on', 'ends_on'])
            ->flatMap(function (Activity $activity) use ($first, $last): array {
                $from = $activity->starts_on->max($first);
                $to = ($activity->ends_on ?? $activity->starts_on)->min($last);
                $dates = [];
                for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                    $dates[] = $day->toDateString();
                }

                return $dates;
            })
            ->unique()->sort()->values()->all();

        return [
            'month' => $first->format('Y-m'),
            'current' => $first->isSameMonth($today),
            'days' => $days,
            'holidays' => $this->dayOffHolidays($first, $last)
                ->map(fn (Holiday $holiday) => ['date' => $holiday->date->toDateString(), 'name' => $holiday->name])
                ->values()->all(),
            'leave' => $this->ownLeave($user, $first, $last)
                ->flatMap(fn (array $entry) => $entry['dates']->map(fn (string $date) => ['date' => $date, 'name' => $this->leaveTitle($entry)]))
                ->values()->all(),
            'colleagues' => $this->colleagueLeave($user, $first),
        ];
    }

    /**
     * @return array<int, array{date: string, name: string}>
     */
    private function colleagueLeave(User $user, Carbon $month): array
    {
        if (! $user->employee || ! $this->unitId) {
            return [];
        }

        return $this->leaveCalendar->leave($month, ['office' => $this->unitId])
            ->reject(fn (array $entry) => $entry['employee_id'] === $user->employee->id)
            ->flatMap(fn (array $entry) => $entry['dates']->map(fn (string $date) => ['date' => $date, 'name' => $entry['name']]))
            ->values()->all();
    }

    /**
     * The person's own leave in a range that stays within two months, one entry
     * per application and month, holding only the dates in the range.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function ownLeave(User $user, Carbon $from, Carbon $to): Collection
    {
        if (! $employee = $user->employee) {
            return collect();
        }

        return collect([$from->copy()->startOfMonth(), $to->copy()->startOfMonth()])
            ->unique(fn (Carbon $month) => $month->format('Y-m'))
            ->flatMap(fn (Carbon $month) => $this->leaveCalendar->leave($month, ['employee' => $employee->id, 'pending' => true]))
            ->map(fn (array $entry) => [...$entry, 'dates' => $entry['dates']->filter(fn (string $date) => $date >= $from->toDateString() && $date <= $to->toDateString())->values()])
            ->filter(fn (array $entry) => $entry['dates']->isNotEmpty())
            ->values();
    }

    /**
     * One list entry per application, under its first day in the window.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function ownLeaveItems(User $user, Carbon $from, Carbon $to): Collection
    {
        return $this->ownLeave($user, $from, $to)->unique('id')->map(fn (array $entry) => [
            'key' => 'leave-'.$entry['id'],
            'type' => 'leave',
            'id' => $entry['id'],
            'date' => $entry['dates']->first(),
            'today' => $entry['dates']->first() === $from->toDateString(),
            'title' => $this->leaveTitle($entry),
            'time' => null,
            'mode' => null,
            'venue' => null,
            'responsible' => null,
            'participants' => null,
            'tags' => [],
            'kind' => Carbon::parse($entry['date_from'])->format('j M').($entry['date_to'] === $entry['date_from'] ? '' : '–'.Carbon::parse($entry['date_to'])->format('j M')),
            'href' => '/my/leave/applications',
            'sort' => $entry['type_name'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function leaveTitle(array $entry): string
    {
        return 'Your '.$entry['type_name'].($entry['status'] === 'approved' ? '' : ' ('.strtolower($entry['status_label']).')');
    }

    /**
     * @return Collection<int, Holiday>
     */
    private function dayOffHolidays(Carbon $from, Carbon $to): Collection
    {
        return $this->holidays->between($from, $to, $this->unitId, true)->filter(fn (Holiday $holiday) => $holiday->type->isDayOff())->values();
    }

    private function parseMonth(?string $month): ?Carbon
    {
        if ($month === null || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $parts) || (int) $parts[1] < 2000 || (int) $parts[1] > 2100) {
            return null;
        }

        return Carbon::create((int) $parts[1], (int) $parts[2], 1, 0, 0, 0, config('app.timezone'));
    }
}
