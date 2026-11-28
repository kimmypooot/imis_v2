<?php

namespace App\Enums;

/**
 * How a row of a Certificate of Employment's compensation table is
 * worked out: a fixed monthly amount (also shown ×12 a year), a fixed
 * annual amount, or a multiple of the monthly basic salary (bonuses).
 */
enum CompensationBasis: string
{
    case Monthly = 'monthly';
    case Annual = 'annual';
    case SalaryMultiple = 'salary_multiple';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Fixed monthly amount',
            self::Annual => 'Fixed annual amount',
            self::SalaryMultiple => 'Multiple of the monthly salary',
        };
    }
}
