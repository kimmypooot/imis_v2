<?php

namespace App\Models;

use App\Enums\CompensationBasis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of the Certificate of Employment's compensation table below the
 * basic salary (PERA, bonuses, cash gifts…), maintained by HRD. Written
 * only by App\Support\HR\EmploymentCertificates\CompensationItems.
 */
class CompensationItem extends Model
{
    protected function casts(): array
    {
        return [
            'basis' => CompensationBasis::class,
            'amount' => 'decimal:2',
            'multiplier' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** The monthly amount, or null for a row shown only a year. */
    public function monthlyFor(float $monthlySalary): ?float
    {
        return $this->basis === CompensationBasis::Monthly ? round((float) $this->amount, 2) : null;
    }

    public function annualFor(float $monthlySalary): float
    {
        return match ($this->basis) {
            CompensationBasis::Monthly => round((float) $this->amount * 12, 2),
            CompensationBasis::Annual => round((float) $this->amount, 2),
            CompensationBasis::SalaryMultiple => round($monthlySalary * (float) $this->multiplier, 2),
        };
    }
}
