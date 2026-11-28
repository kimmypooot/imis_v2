<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\UpdateHrSettingsRequest;
use App\Models\Setting;
use App\Support\Settings\SettingForms;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR → HR Settings: the Human Resources settings group (certifying
 * officer, payroll accountant, SALN, DTR, reminders), for HRD
 * (`hr_settings.manage`). The only place these are changed: System
 * Settings leaves this group out (SettingGroup::onSystemSettings()).
 */
class HrSettingController extends Controller
{
    public function index(SettingForms $forms): Response
    {
        $this->authorize('manageHr', Setting::class);

        $settings = Setting::query()->where('group', SettingGroup::HumanResources)->orderBy('sort_order')->get();

        return Inertia::render('Admin/HR/Settings/Index', [
            'group' => $forms->group(SettingGroup::HumanResources, $settings),
        ]);
    }

    public function update(UpdateHrSettingsRequest $request, SettingForms $forms): RedirectResponse
    {
        $forms->save($request->submittedSettings());

        return back();
    }
}
