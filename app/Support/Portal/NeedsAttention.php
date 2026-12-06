<?php

namespace App\Support\Portal;

use App\Enums\DataCorrectionStatus;
use App\Enums\LdApprovalStatus;
use App\Enums\LeaveApplicationStatus;
use App\Enums\PayrollRunStatus;
use App\Enums\PdsSubmissionStatus;
use App\Enums\PermissionName;
use App\Enums\SalnStatus;
use App\Models\DataCorrectionRequest;
use App\Models\DtrAdjustment;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveApplicationStep;
use App\Models\LeaveCancellationRequest;
use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\Pds\PdsLearningDevelopment;
use App\Models\Pds\PdsSubmission;
use App\Models\Saln;
use App\Models\User;
use App\Support\HR\Dtr\DtrEntryVerification;
use App\Support\HR\Dtr\DtrSheets;
use App\Support\HR\Leave\LeaveApplications;
use App\Support\HR\Leave\WorkingDays;
use App\Support\HR\Payroll\PayslipRequests;
use App\Support\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The dashboard's "Needs your attention" list: what is waiting on this
 * person right now, each with the page that settles it.
 *
 * Two groups. "For others": things to decide or check for other people
 * (leave applications, payslip requests, entered DTR days, PDS
 * submissions, L&D entries, data-correction requests, SALNs, payroll tax
 * and payrolls to finalize), each shown only to someone who may open the
 * page behind it, matching the menu counts in `HrQueues`. "Your own":
 * items sent back to them or still to sign (a returned leave application,
 * SALN or PDS, last month's DTR).
 *
 * Each item says how long it has waited (`waiting`, whole days, from the
 * oldest thing in it) and carries a `flag` when it is urgent: a leave that
 * starts today or tomorrow, anything waiting `attention_urgent_after_days`
 * or more, or last month's DTR still unsigned after the
 * day set in HR Settings (the 5th calendar day under ROO No. 299, s. 2026),
 * both set by HRD in HR Settings. Urgent items come first in their group, then the longest
 * waiting. Only what they can act on; news and figures stay in the tiles
 * and the bell.
 */
class NeedsAttention
{
    public function __construct(
        private readonly LeaveApplications $applications,
        private readonly PayslipRequests $payslips,
        private readonly DtrSheets $sheets,
        private readonly DtrEntryVerification $dtrEntries,
        private readonly WorkingDays $workingDays,
    ) {}

    /**
     * @return array<int, array{key: string, group: string, kind: string, title: string, meta: string, href: string, action: string, count: int, waiting: ?int, flag: ?string}>
     */
    public function for(User $user): array
    {
        $items = $this->forOthers($user);

        if ($employee = $user->employee) {
            array_push($items, ...$this->own($employee));
        }

        $order = ['others' => 0, 'own' => 1];
        usort($items, fn (array $a, array $b): int => [$order[$a['group']], $a['flag'] === null, -($a['waiting'] ?? -1)]
            <=> [$order[$b['group']], $b['flag'] === null, -($b['waiting'] ?? -1)]);

        return $items;
    }

    /**
     * Things to decide or check for other people.
     *
     * @return array<int, array<string, mixed>>
     */
    private function forOthers(User $user): array
    {
        $items = [];

        $queue = $this->applications->queueFor($user);
        if ($queue->isNotEmpty()) {
            $queue->load('application.steps');
            $count = $queue->count();
            $names = $queue->take(2)->map(fn (LeaveApplicationStep $step): string => sprintf(
                '%s (%s, %s)',
                $step->application->employee->user->name,
                $step->application->leaveType->code,
                $this->days((float) $step->application->days),
            ))->implode(' · ');

            $items[] = $this->item('leave-approvals', 'others', 'approve',
                $count === 1 ? 'Approve 1 leave application' : "Approve {$count} leave applications",
                $names.($count > 2 ? ' and '.($count - 2).' more' : ''),
                '/leave/approvals', 'Review', $count,
                $queue->map(fn (LeaveApplicationStep $step) => $this->turnStartedAt($step))->min(),
                $this->startsSoon($queue->map(fn (LeaveApplicationStep $step) => $step->application)),
            );
        }

        if ($user->hasPermission(PermissionName::LeaveManage->value)) {
            // Leave decided on paper: printed forms whose signed copy HRD has yet to record.
            $paper = LeaveApplication::query()->where('status', LeaveApplicationStatus::ForReview)->whereNotNull('signatories')
                ->with(['employee.user', 'leaveType'])->orderBy('submitted_at')->get();
            if ($paper->isNotEmpty()) {
                $count = $paper->count();
                $names = $paper->take(2)->map(fn (LeaveApplication $application): string => sprintf(
                    '%s (%s, %s)', $application->employee->user->name, $application->leaveType->code, $this->days((float) $application->days),
                ))->implode(' · ');

                $items[] = $this->item('leave-decisions', 'others', 'review',
                    $count === 1 ? 'Record the decision on 1 leave form' : "Record the decision on {$count} leave forms",
                    $names.($count > 2 ? ' and '.($count - 2).' more' : ''),
                    '/admin/hr/leave/applications?status=for_review', 'Record', $count,
                    $paper->min(fn (LeaveApplication $application) => $application->submitted_at),
                    // Leave from last month or earlier still undecided after the DTR is due holds up that DTR (ROO No. 299, s. 2026).
                    today()->gt($this->dtrSignDue()) && $paper->contains(fn (LeaveApplication $application) => $application->date_from->lt(today()->startOfMonth())) ? 'Holds up last month\'s DTR' : null,
                );
            }
        }

        if ($user->hasPermission(PermissionName::LeaveManage->value)) {
            $requests = LeaveCancellationRequest::query()->where('status', LeaveCancellationRequest::PENDING)->with('application.employee.user')->orderBy('created_at')->get();
            if ($requests->isNotEmpty()) {
                $count = $requests->count();
                $names = $requests->take(2)->map(fn (LeaveCancellationRequest $request): string => $request->application->employee->user->name)->implode(' · ');

                $items[] = $this->item('leave-cancellations', 'others', 'review',
                    $count === 1 ? 'Decide 1 leave cancellation request' : "Decide {$count} leave cancellation requests",
                    $names.($count > 2 ? ' and '.($count - 2).' more' : ''),
                    '/admin/hr/leave/applications?status=approved', 'Review', $count,
                    $requests->min(fn (LeaveCancellationRequest $request) => $request->created_at),
                );
            }
        }

        $payslips = $this->payslips->queueFor($user);
        if ($payslips->isNotEmpty()) {
            $count = $payslips->count();
            $items[] = $this->item('payslip-approvals', 'others', 'approve',
                $count === 1 ? 'Approve 1 payslip request' : "Approve {$count} payslip requests",
                'Requested by staff, oldest first',
                '/payslips/approvals', 'Review', $count,
                $payslips->min(fn (PayslipRequest $request) => $request->created_at),
            );
        }

        $entries = $this->dtrEntries->pending($user);
        if ($entries->isNotEmpty()) {
            $count = $entries->count();
            $people = $entries->groupBy('employee_id');
            $names = $people->take(2)->map(fn (Collection $days): string => sprintf(
                '%s (%s)', $days->first()->employee->user->name, $this->days((float) $days->count()),
            ))->implode(' · ');

            $items[] = $this->item('dtr-entries', 'others', 'review',
                $count === 1 ? 'Verify 1 day entered in a DTR' : "Verify {$count} days entered in DTRs",
                $names.($people->count() > 2 ? ' and '.($people->count() - 2).' more' : ''),
                '/dtr/entries', 'Verify', $count,
                $entries->min(fn (DtrAdjustment $row) => $row->updated_at),
            );
        }

        if ($user->hasPermission(PermissionName::PdsVerify->value)) {
            $items[] = $this->counted('pds-verifications', PdsSubmission::query()->where('status', PdsSubmissionStatus::Submitted), 'created_at',
                fn (int $n) => $n === 1 ? 'Verify 1 PDS submission' : "Verify {$n} PDS submissions",
                'Signed and sent by staff', '/admin/hr/pds-verifications', 'Verify');
        }

        if ($user->hasPermission(PermissionName::LdApprove->value)) {
            $items[] = $this->counted('ld-reviews', PdsLearningDevelopment::query()->where('approval_status', LdApprovalStatus::Pending), 'created_at',
                fn (int $n) => $n === 1 ? 'Review 1 L&D entry' : "Review {$n} L&D entries",
                'Trainings logged by staff', '/admin/hr/learning-development/reviews', 'Review');
        }

        if ($user->hasPermission(PermissionName::DataCorrectionsReview->value)) {
            $items[] = $this->counted('data-corrections', DataCorrectionRequest::query()->where('status', DataCorrectionStatus::Pending), 'created_at',
                fn (int $n) => $n === 1 ? 'Review 1 data-correction request' : "Review {$n} data-correction requests",
                'Corrections staff asked for in their records', '/admin/hr/corrections', 'Review');
        }

        if ($user->hasAnyPermission([PermissionName::SalnReview->value, PermissionName::SalnManage->value])) {
            $items[] = $this->counted('saln-reviews',
                Saln::query()->where('status', SalnStatus::Received)->whereDoesntHave('employee', fn ($query) => $query->where('user_id', $user->id)),
                'updated_at',
                fn (int $n) => $n === 1 ? 'Review 1 SALN' : "Review {$n} SALNs",
                'Hard copies received by HRD', '/admin/hr/saln/queue', 'Review');
        }

        if ($user->can('enterTax', PayrollRun::class)) {
            $items[] = $this->counted('payroll-tax', PayrollRun::query()->where('status', PayrollRunStatus::WithAccounting), 'submitted_at',
                fn (int $n) => $n === 1 ? 'Enter withholding tax for 1 payroll' : "Enter withholding tax for {$n} payrolls",
                'Sent by HRD; returns to them to finalize', '/payroll/tax-review', 'Open');
        }

        if ($user->hasPermission(PermissionName::PayrollManage->value)) {
            $items[] = $this->counted('payroll-finalize', PayrollRun::query()->where('status', PayrollRunStatus::Returned), 'returned_at',
                fn (int $n) => $n === 1 ? 'Finalize 1 payroll' : "Finalize {$n} payrolls",
                'Withholding tax entered by Accounting', '/admin/hr/payroll', 'Open');
        }

        return array_values(array_filter($items));
    }

    /**
     * The employee's own items: sent back to them, or still to sign.
     *
     * @return array<int, array<string, mixed>>
     */
    private function own(Employee $employee): array
    {
        $items = [];

        LeaveApplication::query()
            ->with('leaveType')
            ->where('employee_id', $employee->id)
            ->where('status', LeaveApplicationStatus::Returned)
            ->latest('updated_at')
            ->limit(3)
            ->get()
            ->each(function (LeaveApplication $application) use (&$items): void {
                $items[] = $this->item("leave-returned-{$application->id}", 'own', 'returned',
                    "{$application->leaveType->name} returned for correction",
                    $application->reference_number.' · '.$application->date_from->format('j M').($application->date_to->isSameDay($application->date_from) ? '' : '–'.$application->date_to->format('j M')),
                    '/my/leave/applications', 'Fix', 1,
                    $application->updated_at,
                    $this->startsSoon(collect([$application])),
                );
            });

        $last = today()->subMonthNoOverflow();
        $toSign = collect($this->sheets->forMonth($employee, $last)['sheets'])
            ->contains(fn (array $sheet): bool => (int) $sheet['totals']['minutes'] > 0 && ($sheet['signature']['status'] ?? null) !== 'valid');
        if ($toSign) {
            $due = $this->dtrSignDue();
            $items[] = $this->item('dtr-generate', 'own', 'generate',
                "Generate your {$last->format('F')} DTR",
                'Due '.$due->format('j M').': generate your daily time record for '.$last->format('F Y').' to record it with HRD and print it',
                '/my/dtr?month='.$last->format('Y-m'), 'Generate', 1,
                null,
                today()->greaterThan($due) ? 'Overdue' : null,
            );
        }

        $employee->salns()
            ->where('status', SalnStatus::Returned)
            ->with('events')
            ->latest('reckoning_date')
            ->get()
            ->each(function (Saln $saln) use (&$items): void {
                $returned = $saln->events->sortByDesc('id')->firstWhere('action', 'returned');

                $items[] = $this->item("saln-returned-{$saln->id}", 'own', 'returned',
                    "SALN {$saln->reckoning_date->year} returned for correction",
                    $returned?->remarks ?: 'Sent back by the SALN Committee',
                    "/my/saln/{$saln->id}", 'Fix', 1,
                    $returned?->created_at ?? $saln->updated_at,
                );
            });

        $pds = $employee->submissions()->latest('id')->first();
        if ($pds?->status === PdsSubmissionStatus::Returned) {
            $items[] = $this->item('pds-returned', 'own', 'returned',
                'PDS returned by HR',
                $pds->remarks ?: 'Correct it and submit it again',
                '/my/pds', 'Fix', 1,
                $pds->reviewed_at ?? $pds->updated_at,
            );
        }

        return $items;
    }

    /**
     * An HR queue shown as one item with its count, or null when empty.
     *
     * @param  Builder<Model>  $query
     * @param  callable(int): string  $title
     * @return array<string, mixed>|null
     */
    private function counted(string $key, $query, string $since, callable $title, string $meta, string $href, string $action): ?array
    {
        $row = $query->toBase()->selectRaw("count(*) as aggregate, min({$since}) as oldest")->first();
        $count = (int) $row->aggregate;

        return $count
            ? $this->item($key, 'others', 'review', $title($count), $meta, $href, $action, $count, $row->oldest ? Carbon::parse($row->oldest) : null)
            : null;
    }

    /**
     * @return array{key: string, group: string, kind: string, title: string, meta: string, href: string, action: string, count: int, waiting: ?int, flag: ?string}
     */
    private function item(string $key, string $group, string $kind, string $title, string $meta, string $href, string $action, int $count, ?CarbonInterface $since, ?string $flag = null): array
    {
        $waiting = $since ? max(0, (int) $since->copy()->startOfDay()->diffInDays(today())) : null;

        if ($flag === null && $waiting !== null && $waiting >= (int) Settings::get('attention_urgent_after_days')) {
            $flag = "Waiting {$waiting} days";
        }

        return compact('key', 'group', 'kind', 'title', 'meta', 'href', 'action', 'count', 'waiting', 'flag');
    }

    /**
     * The day last month's DTR is due this month (HR Settings): the Nth
     * calendar day of the month (ROO No. 299, s. 2026: the 5th, on or
     * before), or the Nth working day, counting weekdays that are not
     * holidays. Also shown on HR Settings, so HRD sees what the settings
     * mean this month.
     */
    public function dtrSignDue(): CarbonInterface
    {
        $wanted = max(1, (int) Settings::get('attention_dtr_sign_due_day'));
        $day = today()->startOfMonth();

        if (Settings::get('attention_dtr_sign_due_basis') !== 'working') {
            return $day->addDays(min($wanted, $day->daysInMonth) - 1);
        }

        $found = 0;

        while (true) {
            if ($this->workingDays->isWorkingDay($day) && ++$found >= $wanted) {
                return $day;
            }

            if ($day->isLastOfMonth()) {
                return $day;
            }

            $day = $day->copy()->addDay();
        }
    }

    /**
     * When this step's turn came: the previous step's action, else the filing.
     */
    private function turnStartedAt(LeaveApplicationStep $step): ?CarbonInterface
    {
        $application = $step->application;

        return $application->steps->where('step', '<', $step->step)->max('acted_at')
            ?? $application->submitted_at
            ?? $application->created_at;
    }

    /**
     * "Leave starts today/tomorrow" when one of these leaves is about to start.
     *
     * @param  Collection<int, LeaveApplication>  $applications
     */
    private function startsSoon(Collection $applications): ?string
    {
        $first = $applications->map(fn (LeaveApplication $application) => $application->date_from)
            ->filter(fn ($date) => $date && $date->isBetween(today(), today()->addDay()))
            ->min();

        return match (true) {
            $first === null => null,
            $first->isToday() => 'Leave starts today',
            default => 'Leave starts tomorrow',
        };
    }

    private function days(float $days): string
    {
        $shown = rtrim(rtrim(number_format($days, 3), '0'), '.');

        return $shown.($days == 1.0 ? ' day' : ' days');
    }
}
