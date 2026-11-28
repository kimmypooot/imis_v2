<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\UpdateSettingsRequest;
use App\Models\Setting;
use App\Support\Admin\TestDataReset;
use App\Support\Settings\SettingForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function index(Request $request, SettingForms $forms): Response
    {
        $this->authorize('viewAny', Setting::class);

        $settings = Setting::query()
            ->orderBy('sort_order')
            ->get()
            ->groupBy(fn (Setting $setting) => $setting->group->value);

        $groups = collect(SettingGroup::cases())
            ->filter(fn (SettingGroup $group) => $group->onSystemSettings() && $settings->has($group->value))
            ->map(fn (SettingGroup $group) => $forms->group($group, $settings[$group->value]))
            ->values();

        return Inertia::render('Admin/Settings/Index', [
            'groups' => $groups,
            // The side column's "Recent changes", for the groups on this page.
            'history' => $forms->history(array_values(array_filter(SettingGroup::cases(), fn (SettingGroup $group) => $group->onSystemSettings()))),
            'canUpdate' => $request->user()->can('update', Setting::class),
            'leaveCreditsPurge' => $request->user()->hasRole(RoleName::SuperAdmin) && $request->user()->can('update', Setting::class)
                ? ['entries' => DB::table('leave_ledger_entries')->count(), 'phrase' => LeaveCreditsPurgeController::PHRASE]
                : null,
            // Development only: the checklist of test data that can be deleted.
            'testDataReset' => $request->user()->hasRole(RoleName::SuperAdmin) && $request->user()->can('update', Setting::class) && config('test_data.reset_allowed')
                ? ['categories' => app(TestDataReset::class)->checklist(), 'phrase' => TestDataResetController::PHRASE]
                : null,
        ]);
    }

    /**
     * Saves one group (see SettingForms::save()). Human Resources is refused
     * here (UpdateSettingsRequest): it is saved from HR → HR Settings only.
     */
    public function update(UpdateSettingsRequest $request, SettingGroup $group, SettingForms $forms): RedirectResponse
    {
        $forms->save($request->submittedSettings());

        return back();
    }
}
