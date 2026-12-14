<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Models\BiometricPunch;
use App\Models\DtrSlip;
use App\Support\HR\Dtr\DtrSlips;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR: HRD verify the signed OBAS and pass slips that come attached to
 * each employee's DTR (ROO No. 299, s. 2026), month by month.
 */
class DtrSlipController extends Controller
{
    public function index(Request $request, DtrSlips $slips): Response
    {
        $this->authorize('viewAny', BiometricPunch::class);

        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::in(['to_verify', 'verified', 'cancelled'])],
        ]);
        $month = Carbon::parse(($filters['month'] ?? today()->format('Y-m')).'-01');

        $query = DtrSlip::query()->with(['employee.user.organizationalUnit', 'verifier:id,name'])
            ->overlapping($month->copy()->startOfMonth(), $month->copy()->endOfMonth())
            ->when($filters['status'] ?? null, fn ($query, $status) => match ($status) {
                'to_verify' => $query->where('status', DtrSlip::FILED)->whereNull('verified_at'),
                'verified' => $query->whereNotNull('verified_at'),
                'cancelled' => $query->where('status', DtrSlip::CANCELLED),
            })
            ->orderBy('date_from')->orderBy('id');

        return Inertia::render('Admin/HR/Dtr/Slips', [
            'filters' => ['month' => $month->format('Y-m'), 'status' => $filters['status'] ?? null],
            'monthLabel' => $month->format('F Y'),
            'slips' => $query->get()->map(fn (DtrSlip $slip) => $slips->row($slip))->values(),
            'canManage' => $request->user()->can('manage', BiometricPunch::class),
        ]);
    }

    /** HRD record the Security Guard's time out and in from the signed pass slip, which verifies it. */
    public function guard(Request $request, DtrSlip $slip, DtrSlips $slips): RedirectResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $data = $request->validate([
            'actual_time_out' => ['required', 'date_format:H:i'],
            'actual_time_in' => ['required', 'date_format:H:i', 'after:actual_time_out'],
        ], ['actual_time_in.after' => 'The guard\'s time in must be after the time out.'], ['actual_time_out' => 'time out', 'actual_time_in' => 'time in']);

        $slips->recordGuardTimes($slip, $data, $request->user());
        $this->audit()->record(AuditEvent::DtrSlipVerified, "Recorded the guard's times on pass slip {$slip->control_number} and verified it", $slip->employee, [
            'control_number' => $slip->control_number,
            'time_out' => $data['actual_time_out'],
            'time_in' => $data['actual_time_in'],
        ]);

        return back()->with('status', "**{$slip->control_number}**: the guard's times are recorded.");
    }

    public function verify(Request $request, DtrSlips $slips): RedirectResponse
    {
        $this->authorize('manage', BiometricPunch::class);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $verified = $slips->verify($data['ids'], $request->user());

        if ($verified->isNotEmpty()) {
            $this->audit()->record(AuditEvent::DtrSlipVerified, "Verified {$verified->count()} OBAS or pass slip(s) against the signed copies", null, [
                'controls' => $verified->pluck('control_number')->all(),
            ]);
        }

        return back()->with('status', $verified->isNotEmpty()
            ? "Verified **{$verified->count()}** ".($verified->count() === 1 ? 'slip' : 'slips').'.'
            : 'Nothing to verify: those are already verified, withdrawn, or your own.');
    }
}
