<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardTip\UpdateDashboardTipRequest;
use App\Models\DashboardTip;
use App\Models\Setting;
use App\Support\Portal\DashboardTips;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Dashboard Tips: the built-in tips on the dashboard's Tip card,
 * each reworded or switched off by the office. Seen with `settings.view`,
 * changed with `settings.update`; changes are audited. Wording equal to
 * the default is stored as no change, so a later default still reaches it.
 */
class DashboardTipController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Setting::class);

        return Inertia::render('Admin/DashboardTips', [
            'tips' => DashboardTips::catalog(),
            'canUpdate' => $request->user()->can('update', Setting::class),
        ]);
    }

    public function update(UpdateDashboardTipRequest $request, string $key): RedirectResponse
    {
        $default = DashboardTips::DEFINITIONS[$key];
        $title = trim($request->validated('title'));
        $body = trim($request->validated('body'));
        $enabled = $request->boolean('enabled');

        DashboardTip::query()->updateOrCreate(['key' => $key], [
            'title' => $title === $default['title'] ? null : $title,
            'body' => $body === $default['body'] ? null : $body,
            'enabled' => $enabled,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit()->record(AuditEvent::DashboardTipUpdated, 'Changed the dashboard tip "'.$default['title'].'"'.($enabled ? '' : ' (switched off)'), null, ['tip' => $key, 'enabled' => $enabled]);

        return back()->with('status', $enabled ? 'Tip saved.' : 'Tip saved and switched off.');
    }

    public function destroy(string $key): RedirectResponse
    {
        $this->authorize('update', Setting::class);

        DashboardTip::query()->where('key', $key)->delete();
        $this->audit()->record(AuditEvent::DashboardTipUpdated, 'Put back the default dashboard tip "'.DashboardTips::DEFINITIONS[$key]['title'].'"', null, ['tip' => $key, 'reset' => true]);

        return back()->with('status', 'Default tip restored.');
    }
}
