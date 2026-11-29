<?php

namespace App\Models;

use App\Enums\LedgerEntryKind;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * HR-6: one entry in someone's leave-credit ledger — the leave card's
 * lines. Append-only: written only by App\Support\HR\Leave\LeaveCredits,
 * never edited or deleted; a mistake is cancelled by a reversing entry.
 *
 * @property int|null $legacy_id the legacy LMS row it was imported from (added in a loop Larastan can't follow)
 */
class LeaveLedgerEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'kind' => LedgerEntryKind::class,
            'amount' => 'decimal:3',
            'period_year' => 'integer',
            'period_month' => 'integer',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<LeaveLedgerEntry, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => 'leave credit entry for '.$this->loadMissing('employee.user')->employee?->user?->name);
    }
}
