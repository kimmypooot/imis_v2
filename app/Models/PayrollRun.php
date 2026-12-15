<?php

namespace App\Models;

use App\Enums\PayrollRunStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * HR-8: one month's payroll, covering the whole month as the General
 * Payroll does and released once, on the last day of the month. Written
 * only by App\Support\HR\Payroll\Payrolls.
 */
class PayrollRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'sequence' => 'integer',
            'status' => PayrollRunStatus::class,
            'release_on' => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'returned_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    /** @return HasMany<PayrollEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(PayrollEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /** A salary differential payroll, apart from the month's regular one. */
    public function isDifferential(): bool
    {
        return $this->kind === 'differential';
    }

    public function isFinalized(): bool
    {
        return $this->status === PayrollRunStatus::Finalized;
    }

    /** The first day of the payroll month. */
    public function month(): Carbon
    {
        return Carbon::create($this->year, $this->month, 1)->startOfDay();
    }

    /**
     * "October 2026".
     *
     * @return Attribute<string, never>
     */
    protected function period(): Attribute
    {
        return Attribute::get(fn (): string => $this->month()->format('F Y')
            .($this->isDifferential() ? ' salary differential'.($this->sequence > 1 ? " no. {$this->sequence}" : '') : ''));
    }

    /** @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => "payroll for {$this->period}");
    }
}
