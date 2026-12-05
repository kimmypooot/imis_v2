<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Certificate of Compensatory Overtime Credits: the hours HRD credited to
 * an employee and the date they stop being valid. The signed paper stays
 * with HRD. One minute is 1/480 of a day.
 */
class CtoCertificate extends Model
{
    public const MINUTES_PER_DAY = 480;

    protected $fillable = ['employee_id', 'minutes', 'issued_on', 'valid_until', 'remarks'];

    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'issued_on' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'lapsed_at' => 'date:Y-m-d',
            'lapsed_days' => 'decimal:3',
            'voided_at' => 'datetime',
        ];
    }

    /** The credit in leave days. */
    public function days(): float
    {
        return round($this->minutes / self::MINUTES_PER_DAY, 3);
    }

    /** @return BelongsTo<LeaveLedgerEntry, $this> */
    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(LeaveLedgerEntry::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
