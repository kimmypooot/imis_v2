<?php

namespace App\Support\HR\Leave;

use App\Models\Employee;
use App\Models\LeaveCardMonth;
use App\Models\LeaveType;
use App\Support\HR\PositionTitles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What is inconsistent on the saved leave cards, and why: months whose own
 * figures don't add up, months earning more than the monthly rate, and cards whose last balance differs from the
 * ledger's at that date. Reads only; HR fixes each on the person's card.
 */
class LeaveCardChecks
{
    public function __construct(private LeaveCardWorkbook $workbook, private LeaveCredits $credits) {}

    /**
     * One row per problem, by employee name, newest month first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function problems(): Collection
    {
        $types = LeaveType::query()->whereIn('code', ['VL', 'SL'])->get()->keyBy('code');

        return Employee::query()->has('leaveCardMonths')
            ->with(['user.organizationalUnit', 'leaveCardMonths' => fn ($months) => $months->orderBy('year')->orderBy('month')])
            ->get()
            ->sortBy(fn (Employee $employee) => $employee->user->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->flatMap(function (Employee $employee) use ($types) {
                $person = [
                    'employee_id' => $employee->id,
                    'name' => $employee->user->name,
                    'position' => PositionTitles::withoutFormer($employee->user->position),
                    'photo_url' => $employee->user->profile_photo_url,
                    'office' => $employee->user->organizationalUnit?->short_name ?: $employee->user->organizationalUnit?->name,
                ];

                return collect($this->workbook->chainBreaks($employee->leaveCardMonths->toArray()))
                    ->map(fn (array $break) => $this->chainProblem($break))
                    ->concat($this->earnedProblems($employee, $types))
                    ->concat($this->ledgerProblems($employee, $types))
                    ->sortByDesc('period')
                    ->map(fn (array $problem) => $person + $problem);
            })
            ->values();
    }

    /**
     * @param  array<string, mixed>  $break  from LeaveCardWorkbook::chainBreaks()
     * @return array<string, mixed>
     */
    private function chainProblem(array $break): array
    {
        $difference = round($break['balance'] - $break['expected'], 3);
        $is = fn (float $value) => $value > 0 && abs(abs($difference) - $value) <= 0.01;
        $month = fn (int $number) => date('F', mktime(0, 0, 0, $number, 1));

        // The likeliest slip, named when the gap is exactly one of the month's figures.
        $why = match (true) {
            $difference > 0 && $is($break['used']) => sprintf('The %s days used were not subtracted.', $this->days($break['used'])),
            $difference < 0 && $is($break['used']) => sprintf('The %s days used were subtracted twice.', $this->days($break['used'])),
            $difference < 0 && $is($break['earned']) => sprintf('The %s days earned were not added.', $this->days($break['earned'])),
            $difference > 0 && $is($break['earned']) => sprintf('The %s days earned were added twice.', $this->days($break['earned'])),
            default => sprintf('The balance is %s %s than last month\'s plus earned less used.', $this->days(abs($difference)), $difference > 0 ? 'higher' : 'lower'),
        };

        if ($break['previous_month'] > 0 && $break['month'] - $break['previous_month'] > 1) {
            $why .= sprintf(' The card has no months between %s and %s.', $month($break['previous_month']), $month($break['month']));
        }

        return [
            'kind' => 'card',
            'period' => sprintf('%04d-%02d', $break['year'], $break['month']),
            'year' => $break['year'],
            'type' => $break['type'],
            'shows' => $break['balance'],
            'expected' => $break['expected'],
            'difference' => $difference,
            'why' => $why,
        ];
    }

    /**
     * Months crediting more than the monthly rate. Less is left alone: leave
     * without pay or a mid-month start pro-rates it.
     *
     * @param  Collection<string, LeaveType>  $types
     * @return array<int, array<string, mixed>>
     */
    private function earnedProblems(Employee $employee, Collection $types): array
    {
        $problems = [];

        foreach ($employee->leaveCardMonths->where('month', '>', 0) as $month) {
            foreach (['VL' => 'Vacation Leave', 'SL' => 'Sick Leave'] as $code => $name) {
                $earned = $month->{strtolower($code).'_earned'};
                $rate = (float) $types->get($code)?->monthly_accrual;
                if ($rate <= 0 || $earned === null || $earned - $rate <= 0.001) {
                    continue;
                }
                $problems[] = [
                    'kind' => 'earned',
                    'period' => sprintf('%04d-%02d', $month->year, $month->month),
                    'year' => $month->year,
                    'type' => $name,
                    'shows' => $earned,
                    'expected' => $rate,
                    'difference' => round($earned - $rate, 3),
                    'why' => sprintf('%s days earned in one month, but the monthly rate is %s. Check the paper card: it may be a typing error or an adjustment entered as earned.', $this->days($earned), $this->days($rate)),
                ];
            }
        }

        return $problems;
    }

    /**
     * The card's last month against the ledger at its end.
     *
     * @param  Collection<string, LeaveType>  $types
     * @return array<int, array<string, mixed>>
     */
    private function ledgerProblems(Employee $employee, Collection $types): array
    {
        $last = $employee->leaveCardMonths->last();
        /** @var LeaveCardMonth $last */
        $end = $last->month > 0 ? Carbon::create($last->year, $last->month, 1)->endOfMonth() : Carbon::create($last->year - 1, 12, 31);
        $problems = [];

        foreach (['VL' => 'Vacation Leave', 'SL' => 'Sick Leave'] as $code => $name) {
            $card = $last->{strtolower($code).'_balance'};
            if ($card === null || ! $types->has($code)) {
                continue;
            }
            $ledger = $this->credits->balance($employee, $types[$code], $end);
            if (abs($card - $ledger) <= 0.01) {
                continue;
            }
            $problems[] = [
                'kind' => 'ledger',
                'period' => $end->format('Y-m'),
                'year' => $end->year,
                'type' => $name,
                'shows' => $card,
                'expected' => $ledger,
                'difference' => round($card - $ledger, 3),
                'why' => 'The card\'s last balance is not what IMIS has on record for that date: an entry was posted, reversed or the month corrected without a matching one. Check the entries on the card and post an adjustment if the card is right.',
            ];
        }

        return $problems;
    }

    private function days(float $value): string
    {
        return number_format($value, 3, '.', '');
    }
}
