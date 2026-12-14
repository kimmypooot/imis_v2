<?php

namespace App\Http\Controllers;

use App\Enums\AuditEvent;
use App\Models\Employee;
use App\Models\LeaveMonetization;
use App\Support\HR\Leave\LeaveMonetizations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR-6c self-service: monetizing Vacation Leave (legacy
 * leave/monetization.php) — what you could convert, at what rate, your
 * requests, and filing or cancelling one.
 */
class MyMonetizationController extends Controller
{
    public function show(Request $request, LeaveMonetizations $monetizations): Response
    {
        $employee = $this->employee($request);

        return Inertia::render('Portal/MyMonetization', [
            'terms' => $monetizations->partialTerms($employee),
            'rules' => [...LeaveMonetizations::limits(), 'divisor' => LeaveMonetizations::WORKING_DAYS_A_MONTH, 'reasons' => LeaveMonetizations::REASONS],
            'requests' => LeaveMonetization::query()->where('employee_id', $employee->id)->latest()->get()
                ->map(fn (LeaveMonetization $item) => $monetizations->present($item)),
        ]);
    }

    public function store(Request $request, LeaveMonetizations $monetizations): RedirectResponse
    {
        $employee = $this->employee($request);
        // A reason makes it the special request (50% or more of VL and SL); without one it is the regular request.
        $data = $request->validate([
            'days' => ['required', 'numeric', 'gt:0', 'max:999'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', Rule::in(array_keys(LeaveMonetizations::REASONS))],
        ]);

        $item = $monetizations->requestPartial($employee, (float) $data['days'], $data['remarks'] ?? null, $request->user(), $data['reason'] ?? null);
        $this->audit()->record(AuditEvent::LeaveMonetizationRequested, "Requested {$item->label}", $item, ['days' => (float) $item->vl_days]);

        return back()->with('status', "Request **{$item->reference_number}** was filed with HR.");
    }

    public function cancel(Request $request, LeaveMonetization $monetization, LeaveMonetizations $monetizations): RedirectResponse
    {
        abort_unless($monetization->employee_id === $this->employee($request)->id, 403);

        $monetizations->cancel($monetization);
        $this->audit()->record(AuditEvent::LeaveMonetizationCancelled, "Cancelled {$monetization->label}", $monetization);

        return back()->with('status', "Request **{$monetization->reference_number}** was cancelled.");
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'HR hasn\'t set up your employee record yet.');

        return $employee;
    }
}
