<?php

namespace App\Http\Controllers;

use App\Support\Portal\DashboardTips;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The dashboard's Tip card: closing a tip hides it for good for this
 * person. A plain request (the card removes the tip itself), so the
 * dashboard is not reloaded.
 */
class DashboardTipController extends Controller
{
    public function dismiss(Request $request, string $key): Response
    {
        DashboardTips::dismiss($request->user(), $key);

        return response()->noContent();
    }
}
