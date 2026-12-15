<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * HR-8: one person's pay in a monthly payroll — a snapshot of who they
 * were then (name, position, item, grade/step, office), their earnings
 * and deductions (lines), and the totals, released once at the end of the
 * month. What a payslip prints.
 */
class PayrollEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'salary_grade' => 'integer',
            'step' => 'integer',
            'basic_salary' => 'decimal:2',
            'gross_pay' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'net_pay' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'differential' => 'array',
        ];
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<PayrollLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => "pay of {$this->name} for ".$this->loadMissing('run')->run?->period);
    }
}
