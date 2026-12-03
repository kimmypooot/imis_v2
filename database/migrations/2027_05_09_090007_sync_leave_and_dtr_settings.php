<?php

use App\Support\Settings\SettingRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * HR Settings: how leave is approved (paper or in IMIS), the date the 1.25
 * charge for the 10-hour compressed workweek starts, and when the DTR is due
 * (ROO No. 299, s. 2026: the 5th calendar day), which replaces the old
 * "working day" setting.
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
