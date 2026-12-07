<?php

namespace App\Support\HR\Leave;

use App\Enums\LedgerEntryKind;
use App\Models\LeaveCardMonth;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\HrUpdate;
use App\Support\Notifications\NotificationTemplates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one-time import of a person's Excel leave card into IMIS. Once their
 * card is in, IMIS keeps the record: they are skipped by later uploads.
 *
 * For each person on the workbook it (1) refreshes the monthly card
 * history and (2) compares the Vacation and Sick Leave balance the card
 * shows at its last month with the ledger's balance at that date. A
 * difference is posted as one visible entry dated that month-end (an
 * "Opening balance" when the person has no entries of that type yet,
 * otherwise an "Adjustment"), so the ledger stays append-only and every
 * correction can be seen, and reversed, on the leave card. nothing is
 * posted when the two already agree.
 */
class LeaveCardSync
{
    /** A difference bigger than this many days is flagged for a second look. */
    public const LARGE = 5.0;

    /** How a sync's entries begin, so the monthly card can tell them from HR's own adjustments. */
    public const PARTICULARS_PREFIX = 'Synced with the leave card file';

    public function __construct(private LeaveCardWorkbook $workbook, private LeaveCredits $credits) {}

    /**
     * What a sync of this workbook would do, person by person.
     *
     * @return Collection<int, array<string, mixed>> the history results, each with a `sync` plan (null when the sheet can't be used)
     */
    public function plan(string $path): Collection
    {
        $types = LeaveType::query()->whereIn('code', ['VL', 'SL'])->get()->keyBy('code');

        $imported = LeaveCardMonth::importedThrough();

        return $this->workbook->history($this->workbook->read($path))->map(function (array $row) use ($types, $imported) {
            if ($row['ready'] && $imported->has($row['employee']->id)) {
                $row['ready'] = false;
                $row['errors'] = ['Already imported. Correct their leave card in IMIS instead.'];
            }

            if (! $row['ready']) {
                return $row + ['sync' => null];
            }

            $anchor = $this->anchor($row['months']);
            $date = Carbon::parse($anchor['date']);
            $employee = $row['employee'];
            $sync = ['date' => $anchor['date'], 'status' => 'in_sync'];

            foreach (['VL' => 'vl', 'SL' => 'sl'] as $code => $key) {
                $card = $anchor[$key];
                if ($card === null) {
                    $sync[$key] = null;

                    continue;
                }

                $type = $types[$code];
                $entries = $employee->leaveLedger()->where('leave_type_id', $type->id);
                $hasEntries = (clone $entries)->exists();
                $hasEarlier = (clone $entries)->whereDate('entry_date', '<=', $date)->exists();
                $system = $this->credits->balance($employee, $type, $date);
                $diff = round($card - $system, 3);

                $sync[$key] = ['card' => $card, 'system' => $system, 'diff' => $diff,
                    'kind' => ! $hasEntries && $card >= 0 ? LedgerEntryKind::Opening->value : LedgerEntryKind::Adjustment->value];

                if ($hasEntries && ! $hasEarlier) {
                    // The system's entries all start after the card's last month: a
                    // difference here isn't one HR can read, so only the history is saved.
                    $sync['status'] = 'check';
                    $row['warnings'][] = "{$code}: the system's entries start after the card's last month; the balance was not adjusted.";
                } elseif (abs($diff) >= 0.0005 && $sync['status'] !== 'check') {
                    // Worst wins: check, then large, then an ordinary adjustment.
                    $sync['status'] = abs($diff) > self::LARGE ? 'large' : ($sync['status'] === 'large' ? 'large' : 'adjust');
                }
            }

            return $row + ['sync' => $sync];
        });
    }

    /**
     * Saves the selected people's history and posts their balance
     * corrections.
     *
     * @param  Collection<int, array<string, mixed>>  $plan  from plan()
     * @param  array<int, int>  $employeeIds  who to sync
     * @return array{people: int, months: int, adjustments: int, openings: int}
     */
    public function apply(Collection $plan, array $employeeIds, User $actor, string $file): array
    {
        $selected = $plan->filter(fn (array $row) => $row['ready'] && in_array($row['employee']->id, $employeeIds, true))->values();
        $counts = ['people' => $selected->count(), 'months' => 0, 'adjustments' => 0, 'openings' => 0];
        $types = LeaveType::query()->whereIn('code', ['VL', 'SL'])->get()->keyBy('code');

        DB::transaction(function () use ($selected, $types, $actor, $file, &$counts) {
            $counts['months'] = $this->workbook->applyHistory($selected);

            foreach ($selected as $row) {
                if ($row['sync']['status'] === 'check') {
                    continue;
                }
                foreach (['VL' => 'vl', 'SL' => 'sl'] as $code => $key) {
                    $line = $row['sync'][$key] ?? null;
                    if ($line === null || abs($line['diff']) < 0.0005) {
                        continue;
                    }

                    (new LeaveLedgerEntry)->forceFill([
                        'employee_id' => $row['employee']->id,
                        'leave_type_id' => $types[$code]->id,
                        'entry_date' => $row['sync']['date'],
                        'kind' => LedgerEntryKind::from($line['kind']),
                        'amount' => $line['diff'],
                        'particulars' => mb_substr(sprintf(self::PARTICULARS_PREFIX.' (%s): card %s, system had %s', basename($file), $line['card'], $line['system']), 0, 500),
                        'recorded_by' => $actor->id,
                    ])->save();
                    $counts[$line['kind'] === LedgerEntryKind::Opening->value ? 'openings' : 'adjustments']++;
                }
            }
        });

        // Tell each person their card was updated (one notice each, not one per month).
        foreach ($selected as $row) {
            $row['employee']->loadMissing('user');
            $through = Carbon::parse($row['sync']['date'] ?? today())->format('F Y');
            $row['employee']->user->notify(new HrUpdate(...NotificationTemplates::render('leave_card_updated', ['through' => $through]), url: '/my/leave'));
        }

        return $counts;
    }

    /**
     * The card's last month with a balance (or the year's brought-forward
     * balance, dated December 31 of the year before).
     *
     * @param  array<int, array<string, mixed>>  $months  oldest first
     * @return array{date: string, vl: ?float, sl: ?float}
     */
    private function anchor(array $months): array
    {
        // Oldest first, a year's brought-forward row (month 0) comes before its months, so the
        // last item is the newest: a card that ends on a new year's brought-forward row ends there.
        $last = end($months);
        $end = $last['month'] > 0
            ? Carbon::create($last['year'], $last['month'], 1)->endOfMonth()
            : Carbon::create($last['year'] - 1, 12, 31);

        return ['date' => $end->toDateString(), 'vl' => $last['vl_balance'], 'sl' => $last['sl_balance']];
    }
}
