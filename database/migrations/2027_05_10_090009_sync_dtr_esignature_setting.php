<?php

use App\Support\Settings\SettingRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * HR Settings: whether the DTR may carry the employee's e-signature. Off by
 * default, as COA requires wet signatures; HRD can turn it on if that changes.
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
