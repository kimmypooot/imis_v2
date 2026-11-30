<?php

namespace Tests\Feature\Console;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Hub\HubLinkSyncTest;
use Tests\TestCase;

class SyncHubLinksCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $kim;

    protected function setUp(): void
    {
        parent::setUp();

        Application::query()->delete();
        Application::factory()->create(['name' => 'CARES', 'short_name' => 'CARES', 'database_name' => 'psed_app']);
        $this->kim = User::factory()->create(['username' => 'kmbanoyo']);
        HubLinkSyncTest::useFakeHubDatabase($this->app);
        DB::connection('hub_test')->table('users')->insert(['username' => 'kmbanoyo', 'imis_user_id' => $this->kim->id + 3]);
    }

    public function test_dry_run_reports_without_changing(): void
    {
        $this->artisan('imis:sync-hub-links')
            ->expectsOutputToContain('1 to change')
            ->expectsOutputToContain('kmbanoyo: '.($this->kim->id + 3).' -> '.$this->kim->id.' (by username)')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();

        $this->assertSame($this->kim->id + 3, (int) DB::connection('hub_test')->table('users')->value('imis_user_id'));
    }

    public function test_apply_fixes_and_records_a_run_without_a_user(): void
    {
        $this->artisan('imis:sync-hub-links', ['system' => 'CARES', '--apply' => true])->assertSuccessful();

        $this->assertSame($this->kim->id, (int) DB::connection('hub_test')->table('users')->value('imis_user_id'));
        $this->assertDatabaseHas('hub_link_sync_runs', ['changed' => 1, 'user_id' => null]);
    }
}
