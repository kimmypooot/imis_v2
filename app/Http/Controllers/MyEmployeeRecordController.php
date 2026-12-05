<?php

namespace App\Http\Controllers;

use App\Http\Resources\EmployeeResource;
use App\Support\HR\EmployeeAssignments;
use App\Support\HR\LoyaltyAwards;
use App\Support\HR\Plantilla\Plantilla;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR-1 self-service: every signed-in person can read their own employee
 * record, with no permission needed. Reading your own record isn't
 * audited. Changes go through HR.
 */
class MyEmployeeRecordController extends Controller
{
    public function show(Request $request, EmployeeAssignments $assignments, Plantilla $plantilla): Response
    {
        $employee = $request->user()->employee()->with(['user.organizationalUnit', 'headDesignations.toUnit'])->first();

        return Inertia::render('Portal/MyEmployeeRecord', [
            // Your saved e-signature image (drawn or uploaded), if any.
            'signatureUrl' => $request->user()->signature_path ? '/my/signature?v='.substr(md5($request->user()->signature_path), 0, 8) : null,
            'employee' => $employee ? EmployeeResource::make($employee) : null,
            'loyaltyLwop' => $employee ? app(LoyaltyAwards::class)->lwop($employee) : null,
            // HR-1b: your own movements between offices.
            'assignments' => $employee ? $assignments->timeline($employee, $request->user()) : null,
            // HR-4: the plantilla items you've held.
            'plantilla' => $employee ? $plantilla->historyOf($employee) : null,
        ]);
    }
}
