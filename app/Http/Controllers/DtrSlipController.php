<?php

namespace App\Http\Controllers;

use App\Models\DtrSlip;
use App\Support\HR\Dtr\DtrSlips;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DTR: the printable slip (the employee's own, or any for HRD), and the
 * page its QR code opens without signing in. That page says only whether the
 * slip is genuine and still in force, with the name and the date: never the
 * purpose (data minimization, RA 10173).
 */
class DtrSlipController extends Controller
{
    public function print(Request $request, DtrSlip $slip, DtrSlips $slips): Response
    {
        $user = $request->user();
        abort_unless($slip->employee()->value('user_id') === $user->id || $user->hasAnyPermission(['dtr.view', 'dtr.manage']), 403);

        return Inertia::render('HR/DtrSlipPrint', ['slip' => $slips->present($slip, $user)]);
    }

    public function verify(string $code): Response
    {
        $slip = DtrSlip::query()->with('employee.user')->where('verify_code', $code)->first();

        if (! $slip) {
            return Inertia::render('DtrSlipVerify', ['state' => 'not_found']);
        }

        return Inertia::render('DtrSlipVerify', [
            'state' => $slip->status === DtrSlip::FILED ? 'valid' : 'cancelled',
            'type_label' => $slip->typeLabel(),
            'control_number' => $slip->control_number,
            'employee' => $slip->employee->user->name,
            'dates' => $slip->date_from->equalTo($slip->date_to)
                ? $slip->date_from->format('F j, Y')
                : $slip->date_from->format('F j, Y').' to '.$slip->date_to->format('F j, Y'),
            'time_label' => $slip->timeLabel(),
        ]);
    }
}
