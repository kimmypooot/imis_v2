<?php

namespace App\Http\Requests\Setting;

use App\Enums\SettingGroup;
use App\Models\Setting;

/**
 * HR → HR Settings: saves the Human Resources group only, with the same
 * per-setting validation and protected-setting rule as System Settings.
 */
class UpdateHrSettingsRequest extends UpdateSettingsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageHr', Setting::class);
    }

    protected function settingsGroup(): SettingGroup
    {
        return SettingGroup::HumanResources;
    }
}
