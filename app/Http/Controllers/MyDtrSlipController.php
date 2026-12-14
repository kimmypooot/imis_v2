<?php

namespace App\Http\Controllers;

use App\Enums\AuditEvent;
use App\Models\DtrSlip;
use App\Support\HR\Dtr\DtrSlips;
use App\Support\HR\Leave\Supervisors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR: your own Official Business Authorization Slips and DTR
 * Adjustment/Pass Slips (ROO No. 299, s. 2026). File one, print it for
 * signing, and attach the signed copy to your DTR when it goes to HRD.
 */
class MyDtrSlipController extends Controller
{
    public function index(Request $request, DtrSlips $slips): Response
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'HR hasn\'t set up your employee record yet.');

        return Inertia::render('Portal/MyDtrSlips', [
            'slips' => DtrSlip::query()->where('employee_id', $employee->id)->latest('id')->limit(200)->get()
                ->map(fn (DtrSlip $slip) => $slips->row($slip))->values(),
            'supervisor' => app(Supervisors::class)->for($employee)['name'],
        ]);
    }

    public function store(Request $request, DtrSlips $slips): RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'HR hasn\'t set up your employee record yet.');

        $data = $request->validate($slips->rules(), DtrSlips::messages());
        $slip = $slips->file($employee, $data);

        $this->audit()->record(AuditEvent::DtrSlipFiled, "Filed {$slip->typeLabel()} {$slip->control_number}", $employee, [
            'control_number' => $slip->control_number,
            'official' => $slip->is_official,
        ]);

        return back()->with('status', "**{$slip->control_number}** is ready. Print it, have it signed, and attach it to your DTR when you submit it to HRD.");
    }

    public function cancel(Request $request, DtrSlip $slip, DtrSlips $slips): RedirectResponse
    {
        abort_unless($slip->employee()->value('user_id') === $request->user()->id, 403);

        $slips->cancel($slip);
        $this->audit()->record(AuditEvent::DtrSlipCancelled, "Cancelled {$slip->typeLabel()} {$slip->control_number}", $slip->employee);

        return back()->with('status', "**{$slip->control_number}** was cancelled.");
    }
}
