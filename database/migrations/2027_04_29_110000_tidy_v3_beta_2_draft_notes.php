<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tidies the 3.0.0-beta.2 What's New draft before it is published: two
 * notes still spoke of the Services directory, which this release removes,
 * and the announcements note is an improvement, not a fix. Only a draft is
 * touched, and only notes still worded as they were written; a note edited
 * by hand under Admin → Changelog is left alone.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    /**
     * @var array<int, array{from: string, to: string}>
     */
    private const REWORDED = [
        [
            'from' => 'Notifications are grouped by day, with an icon for each kind, relative times and an Unread filter. What\'s New is a timeline with the latest release highlighted and filters for New, Improved and Fixed. Announcements, Systems and Services have richer cards and detail pages, and their search updates as you type.',
            'to' => 'Notifications are grouped by day, with an icon for each kind, relative times and an Unread filter. What\'s New is a timeline with the latest release highlighted and filters for New, Improved and Fixed. Announcements and Systems have richer cards and detail pages, and their search updates as you type.',
        ],
        [
            'from' => 'Accounts and roles: every account has an IMIS role (new accounts start as User, and roles can\'t be cleared to nothing), HR staff have their own role, choosing a user\'s profile photo opens a cropper, and Manage Systems, Committees, Offices, Service Categories and Services have Active and Inactive tabs. A Super Administrator can switch the Services directory off in System Settings (Portal).',
            'to' => 'Accounts and roles: every account has an IMIS role (new accounts start as User, and roles can\'t be cleared to nothing), HR staff have their own role, choosing a user\'s profile photo opens a cropper, and Manage Systems, Committees and Offices have Active and Inactive tabs.',
        ],
    ];

    private const ANNOUNCEMENTS_NOTE = 'Announcements read better.%';

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        DB::transaction(function () use ($changelog) {
            $items = fn () => DB::table('changelog_items')->where('changelog_id', $changelog->id);

            foreach (self::REWORDED as $note) {
                $items()->where('description', $note['from'])->update(['description' => $note['to']]);
            }

            $items()->where('type', 'fix')->where('description', 'like', self::ANNOUNCEMENTS_NOTE)->update(['type' => 'improvement']);

            DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // A published release keeps its items; the draft can still be edited under Admin → Changelog.
    }
};
