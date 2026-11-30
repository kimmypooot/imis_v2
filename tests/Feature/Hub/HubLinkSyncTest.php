<?php

namespace Tests\Feature\Hub;

use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\ApplicationRole;
use App\Models\HubLinkSyncRun;
use App\Models\User;
use App\Support\Hub\HubDatabase;
use App\Support\Hub\HubLinkSync;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HubLinkSyncTest extends TestCase
{
    use RefreshDatabase;

    private Application $system;

    protected function setUp(): void
    {
        parent::setUp();

        $this->system = Application::factory()->create(['database_name' => 'hub_test']);
        self::useFakeHubDatabase($this->app);
    }

    /**
     * Points every system at one in-memory SQLite "system database" with a
     * `users` table and an `appointments` table, like CARES.
     */
    public static function useFakeHubDatabase($app): Connection
    {
        config(['database.connections.hub_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('hub_test');
        $connection = DB::connection('hub_test');

        $connection->getSchemaBuilder()->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('imis_user_id')->nullable()->unique();
            $table->string('role')->nullable();
        });
        $connection->getSchemaBuilder()->create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('received_by')->nullable();
            $table->unsignedBigInteger('received_by_imis_id')->nullable();
        });

        $app->instance(HubDatabase::class, new class($connection) extends HubDatabase
        {
            public function __construct(private Connection $fake) {}

            public function connection(Application $application): Connection
            {
                return $this->fake;
            }

            public function forget(Application $application): void {}
        });

        return $connection;
    }

    private function hub(): Connection
    {
        return DB::connection('hub_test');
    }

    private function sync(): HubLinkSync
    {
        return app(HubLinkSync::class);
    }

    /** @return array<string, mixed> */
    private function column(array $report, string $table, string $column): array
    {
        return collect($report['columns'])->first(fn ($c) => $c['table'] === $table && $c['column'] === $column);
    }

    public function test_check_finds_stale_links_by_username(): void
    {
        $kim = User::factory()->create(['username' => 'kmbanoyo']);
        $this->hub()->table('users')->insert(['username' => 'kmbanoyo', 'imis_user_id' => $kim->id + 3]);

        $report = $this->sync()->check($this->system);

        $users = $this->column($report, 'users', 'imis_user_id');
        $this->assertSame(1, $report['to_change']);
        $this->assertSame($kim->id + 3, $users['changes'][0]['old']);
        $this->assertSame($kim->id, $users['changes'][0]['new']);
        $this->assertSame('username', $users['changes'][0]['how']);
        $this->assertSame($kim->id + 3, (int) $this->hub()->table('users')->value('imis_user_id'));
    }

    public function test_secondary_imis_id_columns_match_by_name_beside_them(): void
    {
        $kim = User::factory()->create(['name' => 'Kim Benedick M. Banoyo']);
        $this->hub()->table('appointments')->insert([
            ['received_by' => 'Kim Benedick M. Banoyo', 'received_by_imis_id' => $kim->id + 3],
            ['received_by' => null, 'received_by_imis_id' => 10],
        ]);

        $appointments = $this->column($this->sync()->check($this->system), 'appointments', 'received_by_imis_id');

        $this->assertCount(1, $appointments['changes']);
        $this->assertSame($kim->id, $appointments['changes'][0]['new']);
        $this->assertSame('name', $appointments['changes'][0]['how']);
        $this->assertSame(1, $appointments['unnamed']);
    }

    public function test_ambiguous_name_is_never_linked(): void
    {
        User::factory()->count(2)->create(['name' => 'Juan A. Cruz']);
        $this->hub()->table('users')->insert(['name' => 'Juan A. Cruz', 'imis_user_id' => 999]);

        $users = $this->column($this->sync()->check($this->system), 'users', 'imis_user_id');

        $this->assertSame([], $users['changes']);
        $this->assertSame('name matches several people', $users['unmatched'][0]['why']);
    }

    public function test_shared_email_is_not_used(): void
    {
        User::factory()->create(['email' => 'shared@example.com']);
        User::factory()->create(['email' => 'SHARED@example.com']);
        $this->hub()->table('users')->insert(['email' => 'shared@example.com', 'imis_user_id' => 999]);

        $users = $this->column($this->sync()->check($this->system), 'users', 'imis_user_id');

        $this->assertSame([], $users['changes']);
        $this->assertCount(1, $users['unmatched']);
    }

    public function test_name_override_maps_to_username(): void
    {
        $desiree = User::factory()->create(['username' => 'mtduzon', 'name' => 'Ma. Desiree D. Lampaya']);
        $this->hub()->table('users')->insert(['name' => 'Ma. Desiree D. Duzon-Lampaya', 'imis_user_id' => 999]);

        $users = $this->column($this->sync()->check($this->system), 'users', 'imis_user_id');

        $this->assertSame($desiree->id, $users['changes'][0]['new']);
        $this->assertSame('map', $users['changes'][0]['how']);
    }

    public function test_apply_updates_and_records_old_values(): void
    {
        $actor = User::factory()->create();
        $kim = User::factory()->create(['username' => 'kmbanoyo']);
        $this->hub()->table('users')->insert(['username' => 'kmbanoyo', 'imis_user_id' => $kim->id + 3]);

        $run = $this->sync()->apply($this->system, $actor);

        $this->assertSame($kim->id, (int) $this->hub()->table('users')->value('imis_user_id'));
        $this->assertInstanceOf(HubLinkSyncRun::class, $run);
        $this->assertSame(1, $run->changed);
        $this->assertSame($actor->id, $run->user_id);
        $this->assertDatabaseHas('hub_link_sync_changes', ['hub_link_sync_run_id' => $run->id, 'old_value' => $kim->id + 3, 'new_value' => $kim->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'hub_links.synced']);
        $this->assertSame(0, $this->sync()->check($this->system)['to_change']);
    }

    public function test_apply_recomputes_instead_of_trusting_a_preview(): void
    {
        $kim = User::factory()->create(['username' => 'kmbanoyo']);
        $rowell = User::factory()->create(['username' => 'rmamor']);
        $this->hub()->table('users')->insert(['username' => 'kmbanoyo', 'imis_user_id' => 999]);

        $this->sync()->check($this->system);
        $this->hub()->table('users')->update(['username' => 'rmamor']);
        $this->sync()->apply($this->system, null);

        $this->assertSame($rowell->id, (int) $this->hub()->table('users')->value('imis_user_id'));
        $this->assertNotSame($kim->id, $rowell->id);
    }

    public function test_unique_column_with_two_rows_on_one_person_is_blocked(): void
    {
        User::factory()->create(['username' => 'kmbanoyo', 'email' => 'kim@example.com']);
        $this->hub()->table('users')->insert([
            ['username' => 'kmbanoyo', 'email' => null, 'imis_user_id' => 998],
            ['username' => null, 'email' => 'kim@example.com', 'imis_user_id' => 999],
        ]);

        $users = $this->column($this->sync()->check($this->system), 'users', 'imis_user_id');
        $this->sync()->apply($this->system, null);

        $this->assertNotNull($users['blocked']);
        $this->assertEqualsCanonicalizing([998, 999], $this->hub()->table('users')->pluck('imis_user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_unmatched_rows_are_cleared_when_nullable(): void
    {
        $this->hub()->table('users')->insert(['username' => 'nobody', 'name' => 'No Such Person', 'imis_user_id' => 999]);

        $run = $this->sync()->apply($this->system, null);

        $this->assertNull($this->hub()->table('users')->value('imis_user_id'));
        $this->assertSame(1, $run->cleared);
        $this->assertDatabaseHas('hub_link_sync_changes', ['hub_link_sync_run_id' => $run->id, 'old_value' => 999, 'new_value' => null]);
    }

    public function test_check_sets_each_persons_role_from_their_imis_grant(): void
    {
        [$admin, $user] = $this->roles();
        $kim = User::factory()->create(['username' => 'kmbanoyo']);
        $ana = User::factory()->create(['username' => 'adsantos']);
        $joy = User::factory()->create(['username' => 'jcruz']);
        $lea = User::factory()->create(['username' => 'lreyes']);
        $this->grant($kim, $admin);
        $this->grant($ana, $user);
        $this->grant($joy, $admin);
        $this->hub()->table('users')->insert([
            // Remapped: the row is Kim's now, so it takes Kim's role.
            ['username' => 'kmbanoyo', 'imis_user_id' => $kim->id + 7, 'role' => 'user'],
            ['username' => 'adsantos', 'imis_user_id' => $ana->id, 'role' => 'admin'],
            ['username' => 'jcruz', 'imis_user_id' => $joy->id, 'role' => 'admin'],
            ['username' => 'lreyes', 'imis_user_id' => $lea->id, 'role' => 'admin'],
            ['username' => 'nobody', 'imis_user_id' => 999, 'role' => 'admin'],
        ]);

        $report = $this->sync()->check($this->system);

        $changes = collect($report['roles']['changes'])->keyBy('label');
        $this->assertCount(2, $changes);
        $this->assertSame(['user', 'admin'], [$changes['kmbanoyo']['old'], $changes['kmbanoyo']['new']]);
        $this->assertSame(['admin', 'user'], [$changes['adsantos']['old'], $changes['adsantos']['new']]);
        // Lea has no role in IMIS: her row is left as it is.
        $this->assertSame(1, $report['roles']['ungranted']);
        // One link to fix, one to clear, two roles.
        $this->assertSame(4, $report['to_change']);
        $this->assertSame('admin', $this->hub()->table('users')->where('username', 'adsantos')->value('role'));
    }

    public function test_role_keeps_the_systems_spelling_of_the_code(): void
    {
        $fieldOffice = ApplicationRole::factory()->for($this->system)->create(['code' => 'field_office']);
        $kim = User::factory()->create(['username' => 'kmbanoyo']);
        $ana = User::factory()->create(['username' => 'adsantos']);
        $this->grant($kim, $fieldOffice);
        $this->grant($ana, $fieldOffice);
        $this->hub()->table('users')->insert([
            ['username' => 'kmbanoyo', 'imis_user_id' => $kim->id, 'role' => 'field-office'],
            ['username' => 'adsantos', 'imis_user_id' => $ana->id, 'role' => 'admin'],
        ]);

        $changes = $this->sync()->check($this->system)['roles']['changes'];

        $this->assertCount(1, $changes);
        $this->assertSame('field-office', $changes[0]['new']);
    }

    public function test_apply_writes_roles_and_records_them(): void
    {
        [$admin, $user] = $this->roles();
        $kim = User::factory()->create(['username' => 'kmbanoyo']);
        $this->grant($kim, $admin);
        $this->hub()->table('users')->insert(['username' => 'kmbanoyo', 'imis_user_id' => $kim->id + 7, 'role' => 'user']);

        $run = $this->sync()->apply($this->system, null);

        $this->assertSame(['imis_user_id' => $kim->id, 'role' => 'admin'], array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, (array) $this->hub()->table('users')->first(['imis_user_id', 'role'])));
        $this->assertSame(1, $run->roles_changed);
        $this->assertDatabaseHas('hub_link_sync_changes', ['hub_link_sync_run_id' => $run->id, 'table_name' => 'users', 'column_name' => 'role', 'label' => 'kmbanoyo: user → admin']);
        $this->assertSame($admin->id, $this->system->accessFor($kim)?->application_role_id);
        $this->assertSame(0, $this->sync()->check($this->system)['to_change']);
    }

    /** @return array{0: ApplicationRole, 1: ApplicationRole} */
    private function roles(): array
    {
        return [
            ApplicationRole::factory()->for($this->system)->create(['name' => 'Administrator', 'code' => 'admin']),
            ApplicationRole::factory()->for($this->system)->create(['name' => 'User', 'code' => 'user']),
        ];
    }

    private function grant(User $person, ApplicationRole $role): ApplicationAccess
    {
        $access = $this->system->accessGrants()->make(['user_id' => $person->id, 'application_role_id' => $role->id]);
        $access->save();

        return $access;
    }
}
