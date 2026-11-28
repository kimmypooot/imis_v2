<?php

namespace App\Http\Controllers;

use App\Support\Admin\AdminAttention;
use App\Support\Admin\AdminDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The system administration dashboard: the metric tiles, "Needs
 * attention" (AdminAttention: health problems, expiring tokens, lockouts,
 * accounts due for deactivation, new feedback, ...), then the login
 * trend, recent admin activity and system access (AdminDashboard). It
 * manages nothing itself. Human Resources has its own
 * (Admin\HrDashboardController).
 */
class AdminController extends Controller
{
    public function index(Request $request, AdminAttention $attention): Response
    {
        $this->authorize('access-admin');

        $user = $request->user();

        return Inertia::render('Admin/Index', [
            // Deferred: the health checks touch the disk, cache, scheduler and legacy database.
            'attention' => Inertia::defer(fn () => $attention->for($user)),
            'dashboard' => fn () => (new AdminDashboard($user))->build(),
        ]);
    }
}
