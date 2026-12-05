<?php

namespace App\Support\HR\Leave;

use App\Models\Employee;
use App\Models\LeaveMonetization;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\HR\Plantilla\Plantilla;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HR-6c: the only writer of leave monetization and terminal leave, following
 * the Omnibus Rules on Leave (CSC MC No. 41, s. 1998, as amended) as the CSC
 * teaches them (LACE, April 2026):
 *
 * - Regular monetization of Vacation Leave: the person must have accumulated
 *   at least 15 days of VL, keeps at least 5 after it, and monetizes at most
 *   30 days in a calendar year (HR Settings hold the three numbers).
 * - Special monetization (Sec. 23): 50% or more of VL and SL, for a valid and
 *   justifiable reason (health, financial aid after a calamity, education,
 *   loans, extreme financial need), on the agency head's favorable
 *   recommendation and subject to funds. Vacation Leave goes first: Sick
 *   Leave can be monetized only once the VL is used up (CSC Res. No.
 *   00-0034). HR decides each one.
 * - Terminal leave: all remaining VL and SL, on separation; HR files it.
 *   Amount = the highest monthly salary received in government service × the
 *   days × the constant factor 0.0481927 (MC 41, s. 1998 as amended by MC 14,
 *   s. 1999: 12 ÷ (365 − 104 weekend days − 12 holidays)).
 * - Amount of a monetization: monthly salary ÷ 22 × days, with the salary in
 *   force for the item they hold now (HR-4's plantilla and salary schedule).
 * - HR approves (the credits come off the ledger), rejects with a reason,
 *   then marks an approved request released once paid.
 */
class LeaveMonetizations
{
    public const WORKING_DAYS_A_MONTH = 22.0;

    /** CSC MC No. 41, s. 1998, as amended by MC No. 14, s. 1999: 12 ÷ (365 − (104 + 12)) = 12 ÷ 249. */
    public const TERMINAL_FACTOR = 0.0481927;

    /** The valid reasons for monetizing 50% or more (Sec. 23). */
    public const REASONS = [
        'health' => 'Health, medical or hospital needs of the employee or the immediate family',
        'financial_aid' => 'Financial aid after a calamity or force majeure event',
        'education' => 'Educational needs of the employee or the immediate family',
        'loans' => 'Payment of mortgages or loans entered into for the family\'s benefit',
        'extreme_need' => 'Extreme financial need (food, shelter, clothing)',
        'other' => 'Another analogous case, as the Commission may determine',
    ];

    public function __construct(
        private readonly LeaveCredits $credits,
        private readonly Plantilla $plantilla,
    ) {}

    /**
     * The numbers the rules above run on, from HR Settings.
     *
     * @return array{min_vl: float, keep_vl: float, max_days: float}
     */
    public static function limits(): array
    {
        return [
            'min_vl' => (float) Settings::get('leave_monetization_min_vl'),
            'keep_vl' => (float) Settings::get('leave_monetization_keep_vl'),
            'max_days' => (float) Settings::get('leave_monetization_max_days'),
        ];
    }

    /**
     * What a person could monetize today, and why not.
     *
     * `max_days` is the regular limit; `special_max` is everything they have
     * (VL then SL) for the special route. `issues` stop both (no salary on
     * file, nothing to monetize); `regular_issues` only the regular one.
     *
     * @return array{vl: float, sl: float, max_days: float, special_max: float, used_days: float, monthly_salary: ?float, daily_rate: ?float, issues: array<int, string>, regular_issues: array<int, string>}
     */
    public function partialTerms(Employee $employee): array
    {
        $limits = self::limits();
        $vl = $this->balance($employee, 'VL');
        $sl = $this->balance($employee, 'SL');
        $salary = $this->monthlySalary($employee);
        $used = $this->daysUsedThisYear($employee);
        $max = $vl >= $limits['min_vl'] ? max(0.0, min($limits['max_days'] - $used, $vl - $limits['keep_vl'])) : 0.0;

        $issues = [];
        if ($salary === null) {
            $issues[] = 'Your monthly salary isn\'t on file (no current plantilla item or salary schedule). Contact HR.';
        }
        if ($vl + $sl <= 0) {
            $issues[] = 'You have no Vacation Leave or Sick Leave to monetize.';
        }

        $regular = [];
        if ($vl < $limits['min_vl']) {
            $regular[] = 'You need at least '.$this->plain($limits['min_vl']).' days of Vacation Leave to monetize.';
        } elseif ($used >= $limits['max_days']) {
            $regular[] = 'You have already monetized '.$this->plain($used).' days this year (at most '.$this->plain($limits['max_days']).' a year).';
        } elseif ($max <= 0) {
            $regular[] = 'You must keep at least '.$this->plain($limits['keep_vl']).' days of Vacation Leave after monetizing.';
        }

        return [
            'vl' => $vl,
            'sl' => $sl,
            'max_days' => round($max, 3),
            'special_max' => round(max(0.0, $vl) + max(0.0, $sl), 3),
            'used_days' => round($used, 3),
            'monthly_salary' => $salary,
            'daily_rate' => $salary !== null ? round($salary / self::WORKING_DAYS_A_MONTH, 2) : null,
            'issues' => $issues,
            'regular_issues' => $regular,
        ];
    }

    /**
     * File a monetization. With a reason it is the special route (50% or more
     * of VL and SL); without, the regular one (VL only).
     */
    public function requestPartial(Employee $employee, float $days, ?string $remarks, User $actor, ?string $reason = null): LeaveMonetization
    {
        $terms = $this->partialTerms($employee);

        if ($terms['issues'] !== []) {
            throw ValidationException::withMessages(['days' => implode(' ', $terms['issues'])]);
        }

        if ($reason !== null) {
            if (! array_key_exists($reason, self::REASONS)) {
                throw ValidationException::withMessages(['reason' => 'Choose the reason for monetizing.']);
            }
            if ($days <= 0 || $days > $terms['special_max']) {
                throw ValidationException::withMessages(['days' => "You can monetize up to {$terms['special_max']} days (all your Vacation and Sick Leave)."]);
            }

            // Vacation Leave goes first; Sick Leave only once it is used up.
            $vlDays = min($days, max(0.0, $terms['vl']));

            return $this->create($employee, 'partial', $vlDays, $days - $vlDays, $terms, $remarks, $actor, [
                'mode' => 'special',
                'reason_category' => $reason,
                'amount' => round($terms['monthly_salary'] / self::WORKING_DAYS_A_MONTH * $days, 2),
            ]);
        }

        if ($terms['regular_issues'] !== []) {
            throw ValidationException::withMessages(['days' => implode(' ', $terms['regular_issues'])]);
        }
        if ($days <= 0 || $days > $terms['max_days']) {
            $limits = self::limits();

            throw ValidationException::withMessages(['days' => "You can monetize up to {$terms['max_days']} days (keeping ".$this->plain($limits['keep_vl']).' days of Vacation Leave, at most '.$this->plain($limits['max_days']).' a year). To monetize more for a health, financial or education need, file it with a reason.']);
        }

        return $this->create($employee, 'partial', $days, 0, $terms, $remarks, $actor, [
            'amount' => round($terms['monthly_salary'] / self::WORKING_DAYS_A_MONTH * $days, 2),
        ]);
    }

    /**
     * HR files terminal leave for someone separated (or separating).
     */
    public function requestTerminal(Employee $employee, ?string $remarks, User $actor): LeaveMonetization
    {
        if (! $employee->separation_date) {
            throw ValidationException::withMessages(['employee_id' => 'Record the separation date on their employee record first.']);
        }
        if (LeaveMonetization::query()->where('employee_id', $employee->id)->where('kind', 'terminal')->whereIn('status', ['pending', 'approved', 'released'])->exists()) {
            throw ValidationException::withMessages(['employee_id' => 'Terminal leave was already filed for them.']);
        }

        $terms = $this->partialTerms($employee);
        $highest = $this->highestMonthlySalary($employee);
        if ($highest === null) {
            throw ValidationException::withMessages(['employee_id' => 'Their monthly salary isn\'t on file (no plantilla appointment, salary schedule or service record entry).']);
        }
        if ($terms['vl'] + $terms['sl'] <= 0) {
            throw ValidationException::withMessages(['employee_id' => 'They have no VL or SL left.']);
        }

        $days = max(0, $terms['vl']) + max(0, $terms['sl']);

        return $this->create($employee, 'terminal', max(0, $terms['vl']), max(0, $terms['sl']), $terms, $remarks, $actor, [
            'monthly_salary' => $highest,
            'salary_basis' => 'highest',
            'factor' => self::TERMINAL_FACTOR,
            'amount' => round($highest * $days * self::TERMINAL_FACTOR, 2),
        ]);
    }

    /**
     * The highest monthly salary received at any time in government service:
     * the plantilla appointments held here and the service record entries
     * kept for earlier service elsewhere. Null when there is no salary on file.
     */
    public function highestMonthlySalary(Employee $employee): ?float
    {
        $fromHere = $this->plantilla->historyOf($employee)->pluck('monthly_salary')->filter()->map(fn ($salary) => (float) $salary);
        $fromRecord = $employee->serviceRecordEntries()->whereNotNull('annual_salary')->pluck('annual_salary')->map(fn ($annual) => round((float) $annual / 12, 2));

        $highest = $fromHere->merge($fromRecord)->max();

        return $highest ? (float) $highest : null;
    }

    public function approve(LeaveMonetization $request, User $by, ?string $remarks): void
    {
        $this->assertPending($request);

        DB::transaction(function () use ($request, $by, $remarks) {
            $request->forceFill(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_remarks' => $remarks])->save();

            $what = $request->kind === 'terminal' ? 'Terminal leave' : 'Monetization';
            foreach (['VL' => (float) $request->vl_days, 'SL' => (float) $request->sl_days] as $code => $days) {
                if ($days > 0 && ($type = LeaveType::query()->where('code', $code)->first())) {
                    $this->credits->monetize($request->employee, $type, $days, "{$what}, {$request->reference_number}", $by);
                }
            }
        });
    }

    public function reject(LeaveMonetization $request, User $by, string $reason): void
    {
        $this->assertPending($request);
        $request->forceFill(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_remarks' => $reason])->save();
    }

    public function markReleased(LeaveMonetization $request): void
    {
        if ($request->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Only an approved request can be marked released.']);
        }

        $request->forceFill(['status' => 'released', 'released_at' => now()])->save();
    }

    public function cancel(LeaveMonetization $request): void
    {
        $this->assertPending($request);
        $request->forceFill(['status' => 'cancelled'])->save();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(LeaveMonetization $request): array
    {
        $request->loadMissing(['employee.user', 'decider:id,name']);
        $special = $request->mode === 'special';

        return [
            'id' => $request->id,
            'reference_number' => $request->reference_number,
            'employee_id' => $request->employee_id,
            'name' => $request->employee->user->name,
            'photo_url' => $request->employee->user->profile_photo_url,
            'kind' => $request->kind,
            'kind_label' => $request->kind === 'terminal' ? 'Terminal leave' : ($special ? 'Monetization (50% or more)' : 'Monetization'),
            'mode' => $request->mode,
            'reason' => $special ? (self::REASONS[$request->reason_category] ?? null) : null,
            'vl_days' => (float) $request->vl_days,
            'sl_days' => (float) $request->sl_days,
            'days' => (float) $request->vl_days + (float) $request->sl_days,
            'vl_balance' => (float) $request->vl_balance,
            'sl_balance' => (float) $request->sl_balance,
            'monthly_salary' => (float) $request->monthly_salary,
            'salary_basis' => $request->salary_basis,
            'factor' => $request->factor !== null ? (float) $request->factor : null,
            'amount' => (float) $request->amount,
            'status' => $request->status,
            'remarks' => $request->remarks,
            'decision_remarks' => $request->decision_remarks,
            'decided_by' => $request->decider?->name,
            'created_at' => $request->created_at->toIso8601String(),
            'decided_at' => $request->decided_at?->toIso8601String(),
            'released_at' => $request->released_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{vl: float, sl: float, monthly_salary: ?float}  $terms
     * @param  array{mode?: string, reason_category?: ?string, monthly_salary?: float, salary_basis?: string, factor?: ?float, amount: float}  $extra
     */
    private function create(Employee $employee, string $kind, float $vlDays, float $slDays, array $terms, ?string $remarks, User $actor, array $extra): LeaveMonetization
    {
        $request = new LeaveMonetization;
        $request->forceFill([
            'employee_id' => $employee->id,
            'kind' => $kind,
            'mode' => $extra['mode'] ?? 'regular',
            'reason_category' => $extra['reason_category'] ?? null,
            'vl_days' => round($vlDays, 3),
            'sl_days' => round($slDays, 3),
            'vl_balance' => $terms['vl'],
            'sl_balance' => $terms['sl'],
            'monthly_salary' => $extra['monthly_salary'] ?? $terms['monthly_salary'],
            'salary_basis' => $extra['salary_basis'] ?? 'current',
            'factor' => $extra['factor'] ?? null,
            'amount' => $extra['amount'],
            'calendar_year' => today()->year,
            'status' => 'pending',
            'remarks' => $remarks,
            'requested_by' => $actor->id,
        ])->save();

        $request->forceFill(['reference_number' => sprintf('MON-%d-%05d', today()->year, $request->id)])->save();

        return $request;
    }

    /** Days of regular monetization already requested this calendar year (pending, approved or released). */
    private function daysUsedThisYear(Employee $employee): float
    {
        return (float) LeaveMonetization::query()->where('employee_id', $employee->id)->where('kind', 'partial')->where('mode', 'regular')
            ->where('calendar_year', today()->year)->whereIn('status', ['pending', 'approved', 'released'])->sum('vl_days');
    }

    private function balance(Employee $employee, string $code): float
    {
        $type = LeaveType::query()->where('code', $code)->first();

        return $type ? $this->credits->balance($employee, $type) : 0.0;
    }

    private function monthlySalary(Employee $employee): ?float
    {
        $current = $this->plantilla->historyOf($employee)->firstWhere('current', true);

        return isset($current['monthly_salary']) ? (float) $current['monthly_salary'] : null;
    }

    private function plain(float $days): string
    {
        return rtrim(rtrim(number_format($days, 3, '.', ''), '0'), '.');
    }

    private function assertPending(LeaveMonetization $request): void
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Only a pending request can be changed.']);
        }
    }
}
