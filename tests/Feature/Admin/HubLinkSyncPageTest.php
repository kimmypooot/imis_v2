<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\HubLinkNameOverride;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Hub\HubDatabase;
use App\Support\Hub\HubDatabaseUnavailable;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Hub\HubLinkSyncTest;
use Tests\TestCase;

class HubLinkSyncPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $kim;

    private Application $system;

    protected function setUp(): void
    {
        parent::setUp();

        // Migrations register real hub systems; these tests use their own.
        Application::query()->delete();

        $this->admin = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'hub_links.sync'], ['display_name' => 'Hub Links Sync']));
        $this->admin->roles()->attach($role);

        $this->kim = User::factory()->create(['username' => 'kmbanoyo']);
        $this->system = Application::factory()->create(['name' => 'CARES', 'database_name' => 'psed_app']);

        HubLinkSyncTest::useFakeHubDatabase($this->app);
        DB::connection('hub_test')->table('users')->insert(['username' => 'kmbanoyo', 'imis_user_id' => $this->kim->id + 3]);
    }

    public function test_page_is_super_admin_only(): void
    {
        $someone = User::factory()->create();

        $this->actingAs($someone)->get('/admin/hub-links')->assertForbidden();
        $this->actingAs($someone)->post("/admin/hub-links/{$this->system->id}/check")->assertForbidden();
        $this->actingAs($someone)->post("/admin/hub-links/{$this->system->id}/sync")->assertForbidden();
        $this->assertSame($this->kim->id + 3, (int) DB::connection('hub_test')->table('users')->value('imis_user_id'));
    }

    public function test_index_lists_systems_with_and_without_database(): void
    {
        Application::factory()->create(['name' => 'Fuel Report', 'database_name' => null]);

        $this->actingAs($this->admin)->get('/admin/hub-links')
            ->assertInertia(fn ($page) => $page
                ->component('Admin/HubLinks/Index')
                ->has('systems', 2)
                ->where('systems.0.name', 'CARES')
                ->where('systems.0.status', 'unchecked')
                ->where('systems.1.name', 'Fuel Report')
                ->where('systems.1.status', null)
                ->has('overrides', 2));
    }

    public function test_check_stores_report_without_writing(): void
    {
        $this->actingAs($this->admin)->post("/admin/hub-links/{$this->system->id}/check")->assertRedirect();

        $this->assertSame($this->kim->id + 3, (int) DB::connection('hub_test')->table('users')->value('imis_user_id'));
        $this->actingAs($this->admin)->get('/admin/hub-links')
            ->assertInertia(fn ($page) => $page
                ->where('systems.0.status', 'to_change')
                ->where('systems.0.to_change', 1)
                ->where('systems.0.report.columns.1.changes.0.new', $this->kim->id));
    }

    public function test_sync_applies_and_lists_last_run(): void
    {
        $this->actingAs($this->admin)->post("/admin/hub-links/{$this->system->id}/sync")->assertRedirect()->assertSessionHas('status');

        $this->assertSame($this->kim->id, (int) DB::connection('hub_test')->table('users')->value('imis_user_id'));
        $this->actingAs($this->admin)->get('/admin/hub-links')
            ->assertInertia(fn ($page) => $page
                ->where('systems.0.status', 'up_to_date')
                ->where('systems.0.last_run.changed', 1)
                ->where('systems.0.last_run.by', $this->admin->name));
    }

    public function test_check_all_continues_past_a_system_that_cannot_connect(): void
    {
        $broken = Application::factory()->create(['name' => 'Broken', 'database_name' => 'gone']);
        $working = DB::connection('hub_test');
        $this->app->instance(HubDatabase::class, new class($working) extends HubDatabase
        {
            public function __construct(private Connection $working) {}

            public function connection(Application $application): Connection
            {
                if ($application->database_name === 'gone') {
                    throw new HubDatabaseUnavailable("Can't open gone: Unknown database 'gone'");
                }

                return $this->working;
            }

            public function forget(Application $application): void {}
        });

        $this->actingAs($this->admin)->post('/admin/hub-links/check')->assertRedirect();

        $this->actingAs($this->admin)->get('/admin/hub-links')
            ->assertInertia(fn ($page) => $page
                ->where('systems.0.name', 'Broken')
                ->where('systems.0.status', 'unavailable')
                ->where('systems.0.error', "Can't open gone: Unknown database 'gone'")
                ->where('systems.1.status', 'to_change'));
        $this->assertNotNull($broken);
    }

    public function test_run_downloads_csv_of_old_and_new_values(): void
    {
        $this->actingAs($this->admin)->post("/admin/hub-links/{$this->system->id}/sync");
        $run = $this->system->hubLinkSyncRuns()->firstOrFail();

        $response = $this->actingAs($this->admin)->get("/admin/hub-links/runs/{$run->id}");

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('table,column,row_id,old_value,new_value,label', $csv);
        $this->assertStringContainsString('users,imis_user_id,1,'.($this->kim->id + 3).','.$this->kim->id.',kmbanoyo', $csv);
    }

    public function test_overrides_can_be_added_and_removed(): void
    {
        $this->actingAs($this->admin)->post('/admin/hub-links/overrides', ['name' => 'Kimmy Banoyo', 'username' => 'kmbanoyo'])
            ->assertSessionHasNoErrors();
        $override = HubLinkNameOverride::query()->where('name', 'Kimmy Banoyo')->firstOrFail();

        $this->actingAs($this->admin)->delete("/admin/hub-links/overrides/{$override->id}")->assertRedirect();

        $this->assertModelMissing($override);
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'hub_links.override_changed')->count());
        $this->actingAs($this->admin)->post('/admin/hub-links/overrides', ['name' => 'Someone', 'username' => 'not-in-imis'])
            ->assertSessionHasErrors('username');
    }
}
