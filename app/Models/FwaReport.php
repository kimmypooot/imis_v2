<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * HR-6c: a weekly field activity report (FAR) under a flexible work
 * arrangement — the week's targets and accomplishments, acknowledged by
 * HR. Written only by App\Support\HR\Leave\FlexibleWork.
 */
class FwaReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'week_start' => 'date:Y-m-d',
            'week_end' => 'date:Y-m-d',
            'acknowledged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<FwaArrangement, $this> */
    public function arrangement(): BelongsTo
    {
        return $this->belongsTo(FwaArrangement::class, 'fwa_arrangement_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /** @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => 'field activity report ('.$this->week_start?->toDateString().') of '.$this->loadMissing('employee.user')->employee?->user?->name);
    }
}
