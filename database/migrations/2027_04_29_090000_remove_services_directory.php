<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the Services directory (services, service categories, their
 * `services.*` permissions and the "Show the Services directory" setting)
 * and notes it in the 3.0.0-beta.2 What's New draft. Audit entries that
 * name a service are kept, as the audit log is append-only.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    // At most 500 characters (changelog_items.description).
    private const ENTRY = 'The Services directory and its categories are gone: the portal menu, home page, office pages and search no longer list services, and Admin → Services and Service Categories were removed. It was never filled in; the systems directory and office pages remain the way to find where to go.';

    public function up(): void
    {
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_categories');

        // permission_role rows go with them (cascadeOnDelete).
        DB::table('permissions')->where('name', 'like', 'services.%')->delete();
        DB::table('settings')->where('key', 'portal_services_enabled')->delete();

        $this->noteInDraft();
    }

    public function down(): void
    {
        // Not restored: the feature's code is gone.
    }

    private function noteInDraft(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        DB::transaction(function () use ($changelog) {
            $items = DB::table('changelog_items')->where('changelog_id', $changelog->id);

            if ((clone $items)->where('description', self::ENTRY)->exists()) {
                return;
            }

            DB::table('changelog_items')->insert([
                'changelog_id' => $changelog->id,
                'type' => 'improvement',
                'description' => self::ENTRY,
                'sort_order' => (int) (clone $items)->max('sort_order') + 1,
            ]);

            DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
        });
    }
};
