<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the "OTRS – Maintenance Completed" announcement with the IMIS 3
 * launch: 3.0.0 goes live on Monday, January 4, 2027, the first working day
 * of the year (January 1 is New Year's Day, then a weekend). The announcement
 * is rewritten in place, so it keeps its author and id. Nothing happens if
 * the OTRS announcement isn't there (already replaced, or edited by hand).
 */
return new class extends Migration
{
    private const OLD_SLUG = 'otrs-maintenance-completed';

    private const NEW_SLUG = 'imis-3-launches-on-january-4-2027';

    public function up(): void
    {
        if (DB::table('announcements')->where('slug', self::NEW_SLUG)->exists()) {
            return;
        }

        DB::table('announcements')->where('slug', self::OLD_SLUG)->update([
            'title' => 'IMIS 3 launches on January 4, 2027',
            'slug' => self::NEW_SLUG,
            'summary' => 'The new IMIS officially goes live as version 3.0.0 on Monday, January 4, 2027, the first working day of the year.',
            'body' => implode("\n\n", [
                'IMIS 3, the new Integrated Management Information System of CSC RO VIII, will be officially launched as version 3.0.0 on Monday, January 4, 2027, the first working day of the year.',
                'It has been in beta since October 2026, with a new pre-release every month. Thank you to everyone who used it and sent feedback along the way.',
                "With IMIS 3 you can:\n- file leave and follow its approval\n- view your DTR, payslips, leave card and Service Record\n- fill in and sign your Personal Data Sheet and SALN\n- see the Calendar of Activities\n- sign in with your fingerprint or face on supported devices\n- open the connected systems from one place",
                'If you find a problem or have a suggestion, please send us feedback through IMIS.',
            ]),
            'status' => 'published',
            'publish_at' => now(),
            // Stays up through launch day.
            'expires_at' => '2027-01-05 00:00:00',
            'featured' => true,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Not restored: the OTRS notice had already run its course.
    }
};
