<?php

use App\Support\Settings\SettingRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * System Settings → Security: how long "Keep me signed in" lasts, and whether
 * HR, payroll and admin accounts may use it. Until the rows exist the code
 * uses the defaults (14 days, privileged accounts excluded).
 */
return new class extends Migration
{
    public function up(): void
    {
        SettingRegistry::sync();
    }

    public function down(): void
    {
        // The setting rows are harmless to keep; SettingRegistry owns their definition.
    }
};
