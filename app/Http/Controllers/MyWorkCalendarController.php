<?php

namespace App\Http\Controllers;

use App\Support\HR\Dtr\WorkArrangementCalendar;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everyone's read-only view of the work arrangement calendar (CSC OM No. 26,
 * s. 2026): which weeks are 10-hour compressed workweek days and which are
 * 8-hour days. It holds no personal data, so any signed-in user may read it;
 * only HRD change it (Admin → HR → DTR → Work calendar).
 */
class MyWorkCalendarController extends Controller
{
    public function show(Request $request, WorkArrangementCalendar $calendar): Response
    {
        $year = (int) $request->integer('year', (int) today()->year);
        abort_unless($year >= 2020 && $year <= 2100, 404);

        return Inertia::render('Portal/WorkCalendar', [
            'year' => $year,
            'weeks' => $calendar->year($year),
        ]);
    }
}
