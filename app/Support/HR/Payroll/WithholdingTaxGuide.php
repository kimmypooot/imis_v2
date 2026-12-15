<?php

namespace App\Support\HR\Payroll;

use App\Models\PayrollEntry;
use App\Models\PayrollRun;

/**
 * A suggested withholding tax on compensation for each payslip, for the
 * Accountant III to accept or change: the monthly table of the TRAIN law
 * (RR 11-2018) applied to the gross pay less PERA and the GSIS, PhilHealth
 * and Pag-IBIG contributions. It is only a guide; Accounting enters the tax.
 *
 * shortcut: one month on its own, no year-end adjustment, no 13th month or
 * other non-taxable items, and none for a salary differential; change the
 * table here when the BIR issues a new one.
 */
class WithholdingTaxGuide
{
    /** @var list<array{0: float, 1: float, 2: float}> Lower bound of taxable pay, fixed tax, and rate on the excess. */
    public const MONTHLY_TABLE = [
        [20833.00, 0.00, 0.15],
        [33333.00, 1875.00, 0.20],
        [66667.00, 8541.80, 0.25],
        [166667.00, 33541.80, 0.30],
        [666667.00, 183541.80, 0.35],
    ];

    /** Pay components that are not taxed: PERA, and the mandatory contributions. */
    private const EXEMPT_CODES = ['PERA', 'GSIS-PS', 'PHIC', 'HDMF'];

    public function forMonthlyTaxable(float $taxable): float
    {
        $tax = 0.0;
        foreach (self::MONTHLY_TABLE as [$from, $fixed, $rate]) {
            if ($taxable >= $from) {
                $tax = $fixed + ($taxable - $from) * $rate;
            }
        }

        return round($tax, 2);
    }

    /**
     * The suggested tax by payroll entry id; empty for a salary differential.
     *
     * @return array<int, float>
     */
    public function forRun(PayrollRun $run): array
    {
        if ($run->isDifferential()) {
            return [];
        }

        return $run->entries()->whereNull('cancelled_at')->with('lines.component')->get()
            ->mapWithKeys(fn (PayrollEntry $entry) => [$entry->id => $this->forEntry($entry)])->all();
    }

    public function forEntry(PayrollEntry $entry): float
    {
        $exempt = $entry->lines->filter(fn ($line) => $line->component && in_array($line->component->code, self::EXEMPT_CODES, true))
            ->sum(fn ($line) => (float) $line->amount);

        return $this->forMonthlyTaxable(max(0.0, (float) $entry->gross_pay - $exempt));
    }
}
