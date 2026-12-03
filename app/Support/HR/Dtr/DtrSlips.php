<?php

namespace App\Support\HR\Dtr;

use App\Models\DtrSlip;
use App\Models\Employee;
use App\Models\User;
use App\Support\HR\Leave\Supervisors;
use App\Support\HR\PositionTitles;
use App\Support\Settings\Settings;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * DTR: Official Business Authorization Slips and DTR Adjustment/Pass Slips
 * (ROO No. 299, s. 2026, item 2). The employee files one before the business
 * (so it can't be for a past day), prints it, and has it signed by hand;
 * the signed copies go to HRD with the DTR, and HRD verify them there. Until
 * then the time still counts, marked "to verify".
 *
 * Official business (an OBAS, or a pass slip for official business) is time
 * rendered: the DTR counts it, and it is never charged to leave credits. A
 * personal pass slip is time out of the office: the DTR deducts it as
 * undertime (so it is charged to leave credits with the month's tardiness and
 * undertime), except the part that falls in the lunch hour.
 */
class DtrSlips
{
    /** The most days one slip can cover. */
    public const MAX_DAYS = 31;

    public function __construct(private readonly Supervisors $supervisors) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([DtrSlip::OBAS, DtrSlip::PASS_SLIP])],
            'date_from' => ['required', 'date', 'after_or_equal:today'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'time_from' => ['required', 'date_format:H:i'],
            'time_to' => ['required', 'date_format:H:i', 'after:time_from'],
            'purpose' => ['required', 'string', 'max:1000'],
            'destination' => ['nullable', 'required_if:type,'.DtrSlip::PASS_SLIP, 'string', 'max:150'],
            // A pass slip is either for official business (time rendered) or personal (deducted): the employee must say which.
            'reason_kind' => ['nullable', 'required_if:type,'.DtrSlip::PASS_SLIP, Rule::in(['official', 'personal'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'date_from.after_or_equal' => 'A slip is filed before the official business, not after it: choose today or a later date.',
            'time_to.after' => 'The time back must be after the time out.',
            'destination.required_if' => 'Name the office or place you are going to.',
            'reason_kind.required_if' => 'Choose whether the pass slip is for official business or personal.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public function file(Employee $employee, array $data): DtrSlip
    {
        $from = Carbon::parse($data['date_from'])->startOfDay();
        $to = Carbon::parse($data['date_to'] ?? $data['date_from'])->startOfDay();
        // A pass slip is for one day: the guard's section on it has one time out and one time in.
        if ($data['type'] === DtrSlip::PASS_SLIP) {
            $to = $from->copy();
        }

        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages(['date_to' => 'A slip covers at most '.self::MAX_DAYS.' days.']);
        }
        if (collect(CarbonPeriod::create($from, $to))->every(fn (Carbon $day) => $day->isWeekend())) {
            throw ValidationException::withMessages(['date_from' => 'Those dates are all weekend days.']);
        }

        $isPassSlip = $data['type'] === DtrSlip::PASS_SLIP;
        $supervisor = $this->supervisors->for($employee);

        $slip = DtrSlip::query()->create([
            'employee_id' => $employee->id,
            'type' => $data['type'],
            'verify_code' => Str::lower(Str::random(20)),
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'time_from' => $data['time_from'].':00',
            'time_to' => $data['time_to'].':00',
            'purpose' => trim((string) $data['purpose']),
            'destination' => $isPassSlip ? trim((string) ($data['destination'] ?? '')) : null,
            'is_official' => $isPassSlip ? (($data['reason_kind'] ?? '') === 'official') : true,
            'approver' => $supervisor['name'] ? ['name' => $supervisor['name'], 'position' => $supervisor['position']] : null,
            'status' => DtrSlip::FILED,
        ]);

        $slip->forceFill(['control_number' => sprintf($isPassSlip ? 'PS-%d-%05d' : 'OB-%d-%05d', now()->year, $slip->id)])->save();

        return $slip;
    }

    /** The employee withdraws a slip that is not verified yet. */
    public function cancel(DtrSlip $slip): void
    {
        if ($slip->status !== DtrSlip::FILED || $slip->verified_at !== null) {
            throw ValidationException::withMessages(['status' => 'Only a slip that is not verified yet can be cancelled.']);
        }

        $slip->forceFill(['status' => DtrSlip::CANCELLED])->save();
    }

    /**
     * HRD record the Security Guard's time out and in from the signed pass
     * slip, which verifies it. These are the times the DTR uses; the ones the
     * employee typed are only a reference.
     *
     * @param  array{actual_time_out: string, actual_time_in: string}  $times  H:i
     */
    public function recordGuardTimes(DtrSlip $slip, array $times, User $actor): DtrSlip
    {
        if ($slip->type !== DtrSlip::PASS_SLIP || $slip->status !== DtrSlip::FILED) {
            throw ValidationException::withMessages(['actual_time_out' => 'Only a pass slip that is still in force has the guard\'s times.']);
        }
        if ($slip->employee()->value('user_id') === $actor->id) {
            throw ValidationException::withMessages(['actual_time_out' => 'You can\'t verify your own slip.']);
        }

        $slip->forceFill([
            'actual_time_out' => $times['actual_time_out'].':00',
            'actual_time_in' => $times['actual_time_in'].':00',
            'verified_by' => $actor->id,
            'verified_at' => now(),
        ])->save();

        return $slip;
    }

    /**
     * HRD verify the signed copies that came with the DTR.
     *
     * @param  iterable<int>  $ids
     * @return Collection<int, DtrSlip>
     */
    public function verify(iterable $ids, User $actor): Collection
    {
        $slips = DtrSlip::query()->with('employee.user')->whereIn('id', collect($ids)->all())
            ->where('status', DtrSlip::FILED)->whereNull('verified_at')->get()
            // A pass slip is verified by recording the guard's times (recordGuardTimes).
            ->filter(fn (DtrSlip $slip) => $slip->type === DtrSlip::OBAS && $slip->employee->user_id !== $actor->id);

        foreach ($slips as $slip) {
            $slip->forceFill(['verified_by' => $actor->id, 'verified_at' => now()])->save();
        }

        return $slips->values();
    }

    /**
     * The official business windows by day, for the DTR. Per employee id and
     * date: the window and its slip.
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, array<string, array<int, array{0: Carbon, 1: Carbon, 2: DtrSlip}>>>
     */
    public function officialByDay(array $employeeIds, Carbon $from, Carbon $to): array
    {
        return $this->windowsByDay($employeeIds, $from, $to, true);
    }

    /**
     * The personal pass slip windows by day: time out of the office that the
     * DTR deducts (except the lunch hour).
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, array<string, array<int, array{0: Carbon, 1: Carbon, 2: DtrSlip}>>>
     */
    public function personalByDay(array $employeeIds, Carbon $from, Carbon $to): array
    {
        return $this->windowsByDay($employeeIds, $from, $to, false);
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @return array<int, array<string, array<int, array{0: Carbon, 1: Carbon, 2: DtrSlip}>>>
     */
    private function windowsByDay(array $employeeIds, Carbon $from, Carbon $to, bool $official): array
    {
        $byDay = [];

        foreach (array_chunk($employeeIds, 500) as $chunk) {
            $slips = DtrSlip::query()
                ->whereIn('employee_id', $chunk)->where('status', DtrSlip::FILED)->overlapping($from, $to)
                ->when($official, fn ($query) => $query->where(fn ($query) => $query->where('type', DtrSlip::OBAS)->orWhere('is_official', true)),
                    fn ($query) => $query->where('type', DtrSlip::PASS_SLIP)->where('is_official', false))
                ->orderBy('id')->get();

            foreach ($slips as $slip) {
                foreach (CarbonPeriod::create($slip->date_from, $slip->date_to) as $day) {
                    if ($day->lt($from) || $day->gt($to) || $day->isWeekend()) {
                        continue;
                    }

                    // The guard's recorded times, when HRD have them, over the ones the employee typed.
                    $out = $slip->actual_time_out ?? $slip->time_from;
                    $in = $slip->actual_time_in ?? $slip->time_to;

                    $byDay[$slip->employee_id][$day->toDateString()][] = [
                        $day->copy()->setTimeFromTimeString(substr($out, 0, 5)),
                        $day->copy()->setTimeFromTimeString(substr($in, 0, 5)),
                        $slip,
                    ];
                }
            }
        }

        return $byDay;
    }

    /**
     * Everything the printed form says, worded as the legacy system printed it.
     *
     * @return array<string, mixed>
     */
    public function present(DtrSlip $slip, ?User $viewer = null): array
    {
        $slip->loadMissing('employee.user');
        $user = $slip->employee->user;
        $dates = $slip->date_from->equalTo($slip->date_to)
            ? $slip->date_from->format('F j, Y')
            : $slip->date_from->format('F j, Y').' to '.$slip->date_to->format('F j, Y');

        return [
            'type' => $slip->type,
            'type_label' => $slip->typeLabel(),
            'control_number' => $slip->control_number,
            'status' => $slip->status,
            'office' => 'Civil Service Commission Regional Office VIII (CSC-RO VIII)',
            'agency' => (string) Settings::get('organization_name'),
            'filed_on' => $slip->created_at->timezone(config('app.timezone'))->format('F j, Y'),
            'filed_at' => $slip->created_at->timezone(config('app.timezone'))->format('Y-m-d'),
            'employee_name' => Str::upper($user->name),
            'employee_position' => Str::upper((string) PositionTitles::withoutFormer($user->position)),
            'dates' => $dates,
            'dates_short' => $slip->date_from->equalTo($slip->date_to) ? $slip->date_from->format('M j, Y') : $slip->date_from->format('M j').' – '.$slip->date_to->format('M j, Y'),
            'employee_number' => (string) $slip->employee->employee_number,
            'time_from' => Carbon::parse($slip->time_from)->format('h:iA'),
            'time_to' => Carbon::parse($slip->time_to)->format('h:iA'),
            'time_label' => $slip->timeLabel(),
            'purpose' => Str::upper($slip->purpose),
            'destination' => $slip->destination,
            'is_official' => $slip->is_official,
            'approver_name' => Str::upper((string) ($slip->approver['name'] ?? '')),
            'approver_position' => Str::upper((string) ($slip->approver['position'] ?? '')),
            // From the configured address, so a QR printed on an intranet address still opens outside it.
            'verify_url' => rtrim((string) config('app.url'), '/').route('slips.verify', $slip->verify_code, false),
            'printed_at' => now()->timezone(config('app.timezone'))->format('m/d/Y h:i A'),
            'printed_by' => (string) ($viewer?->email ?? ''),
        ];
    }

    /**
     * One row for a list.
     *
     * @return array<string, mixed>
     */
    public function row(DtrSlip $slip): array
    {
        $slip->loadMissing('employee.user.organizationalUnit', 'verifier:id,name');

        return [
            'id' => $slip->id,
            'control_number' => $slip->control_number,
            'type' => $slip->type,
            'type_label' => $slip->isObas() ? 'OBAS' : 'Pass slip',
            'is_official' => $slip->is_official,
            'employee' => $slip->employee->user->name,
            'photo_url' => $slip->employee->user->profile_photo_url,
            'office' => $slip->employee->user->organizationalUnit?->short_name ?: $slip->employee->user->organizationalUnit?->name,
            'date_from' => $slip->date_from->toDateString(),
            'date_to' => $slip->date_to->toDateString(),
            'time_label' => $slip->timeLabel(),
            'guard_label' => $slip->hasGuardTimes() ? Carbon::parse($slip->actual_time_out)->format('h:iA').' to '.Carbon::parse($slip->actual_time_in)->format('h:iA') : null,
            'actual_time_out' => $slip->actual_time_out ? substr($slip->actual_time_out, 0, 5) : null,
            'actual_time_in' => $slip->actual_time_in ? substr($slip->actual_time_in, 0, 5) : null,
            'purpose' => $slip->purpose,
            'destination' => $slip->destination,
            'status' => $slip->status,
            'verified_at' => $slip->verified_at?->toIso8601String(),
            'verified_by' => $slip->verifier?->name,
            'filed_at' => $slip->created_at->toIso8601String(),
        ];
    }
}
