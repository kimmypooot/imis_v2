<?php

namespace App\Support\Portal;

use App\Models\User;
use App\Support\HR\Leave\LeaveCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The dashboard's "Out this week": who in the person's own division is on
 * approved leave in the next 7 days. Names and dates only: the type of leave,
 * the reason and the application stay private (RA 10173), and leave that is
 * still waiting for a decision is not shown. Division is the person's own
 * organizational unit, as on the portal leave calendar.
 */
class OutThisWeek
{
    /** Today and the six days after it, as on "Coming up". */
    public const DAYS = 7;

    public function __construct(private readonly LeaveCalendar $calendar) {}

    /**
     * @return array{items: list<array{name: string, photo_url: ?string, from: string, to: string, today: bool, half_day: bool}>, division: ?string}|null null when this person has no employee record or division
     */
    public function for(User $user): ?array
    {
        $employee = $user->employee;
        $unitId = $user->organizational_unit_id;

        if (! $employee || ! $unitId) {
            return null;
        }

        $from = today();
        $to = $from->copy()->addDays(self::DAYS - 1);
        $window = fn (string $date): bool => $date >= $from->toDateString() && $date <= $to->toDateString();

        $items = $this->approvedLeave($from, $to, $unitId)
            ->reject(fn (array $entry) => $entry['employee_id'] === $employee->id)
            ->map(function (array $entry) use ($window, $from) {
                $dates = $entry['dates']->filter($window)->sort()->values();

                return $dates->isEmpty() ? null : [
                    'name' => $entry['name'],
                    'photo_url' => $entry['photo_url'],
                    'from' => $dates->first(),
                    'to' => $dates->last(),
                    'today' => $dates->contains($from->toDateString()),
                    'half_day' => (bool) $entry['is_half_day'],
                ];
            })
            ->filter()
            ->sortBy([['from', 'asc'], ['name', 'asc']])
            ->values()
            ->all();

        return ['items' => $items, 'division' => $user->organizationalUnit?->short_name ?: $user->organizationalUnit?->name];
    }

    /**
     * Approved leave in the division over the window, one entry per application
     * with the dates in it (the calendar works a month at a time, so a week that
     * crosses two months is read from both and joined).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function approvedLeave(Carbon $from, Carbon $to, int $unitId): Collection
    {
        return collect([$from->copy()->startOfMonth(), $to->copy()->startOfMonth()])
            ->unique(fn (Carbon $month) => $month->format('Y-m'))
            ->flatMap(fn (Carbon $month) => $this->calendar->leave($month, ['office' => $unitId]))
            ->groupBy('id')
            ->map(fn (Collection $parts) => [...$parts->first(), 'dates' => $parts->flatMap(fn (array $part) => $part['dates'])->unique()->values()])
            ->values();
    }
}
