<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * HR-6: one month of an imported leave card (VL and SL: earned, used,
 * month-end balance, and the card's own notes). History for display only,
 * never read for balances — the ledger is the record of what's left.
 * HR can also type in a month (`entered_in_imis`), and correct one; the figures as imported stay in `imported_values`.
 */
class LeaveCardMonth extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'vl_earned' => 'float',
            'vl_used' => 'float',
            'vl_balance' => 'float',
            'sl_earned' => 'float',
            'sl_used' => 'float',
            'sl_balance' => 'float',
            'imported_values' => 'array',
            'entered_in_imis' => 'boolean',
            'corrected_at' => 'datetime',
        ];
    }

    /**
     * The last month (as year*100+month) each imported card reaches; credits
     * up to it are on the card, and IMIS takes over after it. A year's
     * brought-forward row (month 0) counts as the end of the year before.
     *
     * @return Collection<int, int> employee id => last month covered
     */
    public static function importedThrough(): Collection
    {
        return static::query()->toBase()->where('entered_in_imis', false)
            ->selectRaw('employee_id, max(year * 100 + month) as through')
            ->groupBy('employee_id')
            ->pluck('through', 'employee_id')
            ->map(fn ($value) => (int) $value);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
