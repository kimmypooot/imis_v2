<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Marks a system as connected to the IMIS hub (its launches carry a sign-in
 * token), set from Manage Systems instead of only `SSO_HUB_HOSTS`. Systems
 * already listed there are marked connected, so the page shows them so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->timestamp('hub_connected_at')->nullable()->after('feed_key');
        });

        $hosts = array_map(Str::lower(...), config('legacy.sso.hub_hosts', []));

        if ($hosts === []) {
            return;
        }

        DB::table('applications')->whereNotNull('url')->get(['id', 'url'])->each(function (object $system) use ($hosts) {
            $host = Str::lower((string) parse_url($system->url, PHP_URL_HOST));
            $port = parse_url($system->url, PHP_URL_PORT);

            if ($host !== '' && in_array($host.($port ? ':'.$port : ''), $hosts, true)) {
                DB::table('applications')->where('id', $system->id)->update(['hub_connected_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn('hub_connected_at');
        });
    }
};
