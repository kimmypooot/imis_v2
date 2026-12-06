<?php

namespace App\Support\Executive\Sources;

use App\Enums\EmploymentStatus;
use App\Enums\PermissionName;
use App\Models\BiometricPunch;
use App\Models\Employee;
use App\Support\HR\Dtr\DailyTimeRecord;
use App\Support\HR\Dtr\EmployeePunches;
use Illuminate\Database\Eloquent\Builder;

/**
 * Attendance, from the DTR: for the last finished month (the current one is
 * still being filled in), how many permanent employees were late at least
 * once and how many absences there were. Totals only, never a person.
 *
 * Only employees with at least one punch that month are counted: someone
 * whose biometric log hasn't been uploaded would otherwise show as absent
 * every working day. The note says how many are left out.
 */
class AttendanceSource implements MetricSource
{
    public function __construct(private readonly DailyTimeRecord $record = new DailyTimeRecord) {}

    public function key(): string
    {
        return 'attendance';
    }

    public function label(): string
    {
        return 'Attendance';
    }

    public function kind(): string
    {
        return 'module';
    }

    public function collect(): array
    {
        $month = now()->subMonthNoOverflow()->startOfMonth();
        $from = $month->copy();
        $to = $month->copy()->endOfMonth()->startOfDay();
        $permanent = Employee::query()->with('user.organizationalUnit')
            ->where('employment_status', EmploymentStatus::Permanent)
            ->where(fn (Builder $query) => $query->whereNull('separation_date')->orWhereDate('separation_date', '>=', $from->toDateString()))
            ->get();
        $punched = BiometricPunch::query()->whereNull('voided_at')
            ->where('punched_at', '>=', $from->copy()->addHours(EmployeePunches::DAY_STARTS_AT)->format('Y-m-d H:i:s'))
            ->where('punched_at', '<', $to->copy()->addDay()->addHours(EmployeePunches::DAY_STARTS_AT)->format('Y-m-d H:i:s'))
            ->distinct()->pluck('biometric_id');
        $employees = $permanent->filter(fn (Employee $employee) => filled($employee->biometric_id) && $punched->contains($employee->biometric_id))->values();
        $leftOut = $permanent->count() - $employees->count();
        $gap = $leftOut > 0 ? " ({$leftOut} left out: no biometric log uploaded for the month)" : '';

        $records = $employees->isEmpty() ? [] : $this->record->buildMany($employees, $from, $to);
        $late = $employees->filter(fn (Employee $employee) => (int) ($records[$employee->id]['totals']['late_count'] ?? 0) > 0);
        $absences = (int) $employees->sum(fn (Employee $employee) => (int) ($records[$employee->id]['totals']['absences'] ?? 0));
        $link = ['href' => '/admin/hr/dtr', 'permission' => PermissionName::DtrView->value];

        return [
            [
                'key' => 'attendance.late_rate',
                'label' => 'Staff who were late at least once',
                'value' => $employees->isEmpty() ? null : round($late->count() / $employees->count() * 100, 1),
                'unit' => 'percent',
                'period' => $month->format('F Y'),
                'note' => "{$late->count()} of {$employees->count()} permanent employees".$gap,
                'breakdown' => Staff::byOffice($late, Staff::office(...)),
                ...$link,
            ],
            [
                'key' => 'attendance.absences',
                'label' => 'Days absent without leave',
                'value' => $absences,
                'unit' => 'days',
                'period' => $month->format('F Y'),
                'note' => "Among {$employees->count()} employees with a biometric log".$gap,
                ...$link,
            ],
        ];
    }
}
