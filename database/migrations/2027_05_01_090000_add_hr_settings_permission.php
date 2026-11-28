<?php

use App\Enums\PermissionName;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCache;
use App\Support\Settings\SettingRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * HR Settings: adds `hr_settings.manage` and gives it to HR Staff, so HRD
 * can change the Human Resources settings (now including the "Needs your
 * attention" reminders) without System Settings. Also creates the new
 * reminder settings' rows. HrRoleSeeder does the same on a fresh install.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => PermissionName::HrSettingsManage->value],
            ['display_name' => 'Hr Settings Manage', 'description' => 'Permission to hr_settings.manage.'],
        );

        Role::query()->where('name', 'hr-officer')->first()?->permissions()->syncWithoutDetaching([$permission->id]);

        SettingRegistry::sync();
        PermissionCache::flush();
    }

    public function down(): void
    {
        Permission::query()->where('name', PermissionName::HrSettingsManage->value)->get()
            ->each(function (Permission $permission) {
                $permission->roles()->detach();
                $permission->delete();
            });

        PermissionCache::flush();
    }
};
