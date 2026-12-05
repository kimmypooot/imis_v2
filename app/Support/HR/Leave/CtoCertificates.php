<?php

namespace App\Support\HR\Leave;

use App\Enums\LedgerEntryKind;
use App\Models\CtoCertificate;
use App\Models\Employee;
use App\Models\LeaveLedgerEntry;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Compensatory Time Off. HRD enters each Certificate of Compensatory
 * Overtime Credits (hours, minutes, issue and validity dates); the hours
 * go on the leave card as days (8 hours = 1 day) under the CTO leave
 * type, which the employee then files like any leave. What is unused when
 * a certificate expires lapses, posted by `imis:lapse-cto`. Credits taken
 * count against the certificate that expires first, so what lapses is
 * only what the person could not have used in time.
 */
class CtoCertificates
{
    public const CODE = 'CTO';

    public function __construct(private readonly LeaveCredits $credits) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'hours' => ['required', 'integer', 'between:0,999'],
            'minutes' => ['required', 'integer', 'between:0,59'],
            'issued_on' => ['required', 'date', 'after:1990-01-01'],
            'valid_until' => ['required', 'date', 'after_or_equal:issued_on'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated by rules()
     */
    public function record(Employee $employee, array $data, User $actor): CtoCertificate
    {
        $minutes = (int) $data['hours'] * 60 + (int) $data['minutes'];

        if ($minutes <= 0) {
            throw ValidationException::withMessages(['hours' => 'Enter the hours or minutes on the certificate.']);
        }

        $type = LeaveType::query()->where('code', self::CODE)->first();

        if ($type === null) {
            throw ValidationException::withMessages(['hours' => 'The Compensatory Time Off leave type is missing; add it under Leave Types first.']);
        }

        return DB::transaction(function () use ($employee, $data, $minutes, $type, $actor) {
            $certificate = new CtoCertificate([
                'employee_id' => $employee->id,
                'minutes' => $minutes,
                'issued_on' => $data['issued_on'],
                'valid_until' => $data['valid_until'],
                'remarks' => $data['remarks'] ?? null,
            ]);
            $certificate->forceFill(['recorded_by' => $actor->id]);

            $entry = $this->credits->post($employee, $type, LedgerEntryKind::Grant, $certificate->days(), Carbon::parse($data['issued_on']),
                sprintf('CTO credits, %s, valid until %s', self::hours($minutes), Carbon::parse($data['valid_until'])->format('M j, Y')), $actor);

            $certificate->forceFill(['ledger_entry_id' => $entry->id])->save();

            return $certificate;
        });
    }

    /**
     * Takes a certificate entered by mistake off the card (the entry is
     * reversed, not deleted). Only a certificate whose credits are all still there.
     */
    public function void(CtoCertificate $certificate, string $reason, User $actor): void
    {
        if ($certificate->voided_at !== null || $certificate->lapsed_at !== null) {
            throw ValidationException::withMessages(['reason' => 'This certificate is already voided or lapsed.']);
        }

        $type = LeaveType::query()->where('code', self::CODE)->first();
        if ($type && round($this->credits->balance($certificate->employee, $type) - $certificate->days(), 3) < 0) {
            throw ValidationException::withMessages(['reason' => 'Some of these credits are already used; voiding would leave a negative balance. Reverse the leave first.']);
        }

        DB::transaction(function () use ($certificate, $reason, $actor) {
            $entry = $certificate->ledgerEntry;
            if ($entry && ! LeaveLedgerEntry::query()->where('reverses_id', $entry->id)->exists()) {
                $this->credits->reverse($entry, "CTO certificate voided: {$reason}", $actor);
            }

            $certificate->forceFill(['voided_at' => now()])->save();
        });
    }

    /**
     * Each live certificate with what is left of it, soonest-to-expire first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(Employee $employee): array
    {
        $type = LeaveType::query()->where('code', self::CODE)->first();
        $certificates = CtoCertificate::query()->where('employee_id', $employee->id)->orderBy('valid_until')->orderBy('id')->get();

        $left = [];
        $available = $type ? $this->credits->balance($employee, $type) : 0.0;
        foreach ($certificates->reject(fn (CtoCertificate $certificate) => $certificate->voided_at || $certificate->lapsed_at)->reverse() as $certificate) {
            $left[$certificate->id] = min($certificate->days(), max(0.0, $available));
            $available = round($available - $left[$certificate->id], 3);
        }

        return $certificates->map(function (CtoCertificate $certificate) use ($left) {
            $remaining = $left[$certificate->id] ?? 0.0;

            return [
                'id' => $certificate->id,
                'credited' => self::hours($certificate->minutes),
                'credited_days' => $certificate->days(),
                'issued_on' => $certificate->issued_on->toDateString(),
                'valid_until' => $certificate->valid_until->toDateString(),
                'remaining_days' => $remaining,
                'remaining' => self::hours((int) round($remaining * CtoCertificate::MINUTES_PER_DAY)),
                'lapsed_days' => $certificate->lapsed_days !== null ? (float) $certificate->lapsed_days : null,
                'remarks' => $certificate->remarks,
                'status' => match (true) {
                    $certificate->voided_at !== null => 'voided',
                    $certificate->lapsed_at !== null => 'lapsed',
                    $certificate->valid_until->lt(today()) => 'expired',
                    $remaining <= 0 => 'used',
                    default => 'valid',
                },
            ];
        })->reverse()->values()->all();
    }

    /**
     * What an employee sees: only how much is left and when the soonest of it
     * expires, never the certificates themselves (HRD keep those).
     *
     * @return array{remaining: string, days: float, expires_on: string}|null null when none is left
     */
    public function summary(Employee $employee): ?array
    {
        $live = collect($this->rows($employee))->where('status', 'valid')->where('remaining_days', '>', 0);

        if ($live->isEmpty()) {
            return null;
        }

        $days = round($live->sum('remaining_days'), 3);

        return [
            'remaining' => self::hours((int) round($days * CtoCertificate::MINUTES_PER_DAY)),
            'days' => $days,
            'expires_on' => $live->min('valid_until'),
        ];
    }

    /**
     * Posts the lapse of every certificate that expired before the date.
     * Safe to run again: a certificate lapses once.
     *
     * @return array{certificates: int, days: float}
     */
    public function lapseExpired(?Carbon $on = null, ?User $actor = null): array
    {
        $on ??= today();
        $type = LeaveType::query()->where('code', self::CODE)->first();
        $result = ['certificates' => 0, 'days' => 0.0];

        if ($type === null) {
            return $result;
        }

        $employeeIds = CtoCertificate::query()->whereNull('lapsed_at')->whereNull('voided_at')->whereDate('valid_until', '<', $on)->pluck('employee_id')->unique();

        foreach (Employee::query()->whereIn('id', $employeeIds)->get() as $employee) {
            $remaining = collect($this->rows($employee))->filter(fn (array $row) => in_array($row['status'], ['expired', 'used'], true) && $row['valid_until'] < $on->toDateString());

            foreach ($remaining as $row) {
                $certificate = CtoCertificate::query()->find($row['id']);
                $days = (float) $row['remaining_days'];

                DB::transaction(function () use ($certificate, $days, $employee, $type, $actor) {
                    if ($days > 0) {
                        $this->credits->post($employee, $type, LedgerEntryKind::Lapse, -$days, $certificate->valid_until,
                            sprintf('Unused CTO credits lapsed on %s', $certificate->valid_until->format('M j, Y')), $actor);
                    }
                    $certificate->forceFill(['lapsed_at' => $certificate->valid_until, 'lapsed_days' => $days])->save();
                });

                $result['certificates']++;
                $result['days'] += $days;
            }
        }

        return $result;
    }

    /** "12 hrs 3 mins" */
    public static function hours(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return trim(($hours ? $hours.' '.($hours === 1 ? 'hr' : 'hrs') : '').' '.($rest ? $rest.' '.($rest === 1 ? 'min' : 'mins') : '')) ?: '0 hrs';
    }
}
