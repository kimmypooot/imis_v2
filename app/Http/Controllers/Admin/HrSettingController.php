<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setting\UpdateHrSettingsRequest;
use App\Models\Setting;
use App\Support\Portal\NeedsAttention;
use App\Support\Settings\SettingForms;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR → HR Settings: the Human Resources settings group (certifying
 * officer, payroll accountant, SALN, DTR, reminders), for HRD
 * (`hr_settings.manage`). The only place these are changed: System
 * Settings leaves this group out (SettingGroup::onSystemSettings()).
 * Beside the form: what the saved reminder settings mean this month, and
 * the latest changes from the audit log.
 */
class HrSettingController extends Controller
{
    public function index(SettingForms $forms, NeedsAttention $attention): Response
    {
        $this->authorize('manageHr', Setting::class);

        $settings = Setting::query()->where('group', SettingGroup::HumanResources)->orderBy('sort_order')->get();
        $last = today()->subMonthNoOverflow();

        return Inertia::render('Admin/HR/Settings/Index', [
            'group' => $forms->group(SettingGroup::HumanResources, $settings),
            'reminders' => [
                'urgent_after_days' => (int) Settings::get('attention_urgent_after_days'),
                'dtr_due_day' => (int) Settings::get('attention_dtr_sign_due_day'),
                'dtr_due_basis' => (string) Settings::get('attention_dtr_sign_due_basis'),
                'dtr_due' => $attention->dtrSignDue()->toDateString(),
                'dtr_month' => $last->format('F Y'),
            ],
            'history' => $forms->history([SettingGroup::HumanResources]),
        ]);
    }

    public function update(UpdateHrSettingsRequest $request, SettingForms $forms): RedirectResponse
    {
        $forms->save($request->submittedSettings());

        return back();
    }
}
