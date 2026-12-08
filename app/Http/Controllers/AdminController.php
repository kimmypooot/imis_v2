<?php

namespace App\Http\Controllers;

use App\Support\Admin\AdminAttention;
use App\Support\Admin\AdminDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin command center: server status and "Needs attention"
 * (AdminAttention), then security, accounts, recent changes and trends
 * (AdminDashboard). It manages nothing itself. Human Resources has its own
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
            'status' => Inertia::defer(fn () => $attention->status($user)),
            'dashboard' => fn () => (new AdminDashboard($user))->build(),
        ]);
    }
}
