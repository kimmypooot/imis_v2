<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DTR: HRD's correction for one employee on one day. Raw punches are
 * never edited; the adjustment sits beside them.
 */
class DtrAdjustment extends Model
{
    use HasFactory;

    public const KINDS = ['credit', 'travel', 'times'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'entered_by_employee' => 'boolean', 'verified_at' => 'datetime'];
    }

    /** The hours worked an employee entered instead of times, as 8 or 7.5; null when there are none. */
    public function hours(): int|float|null
    {
        if ($this->worked_minutes === null) {
            return null;
        }

        return $this->worked_minutes % 60 === 0 ? intdiv($this->worked_minutes, 60) : round($this->worked_minutes / 60, 2);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
