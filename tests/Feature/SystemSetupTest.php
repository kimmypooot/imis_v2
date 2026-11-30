<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\ApplicationRole;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * imis:export-systems and imis:import-systems: carrying the system setup
 * (systems, roles, access) to a fresh install after the legacy import.
 */
class SystemSetupTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/system-setup-'.uniqid().'.json');
        File::ensureDirectoryExists(dirname($this->path));
    }

    protected function tearDown(): void
    {
        File::delete($this->path);

        parent::tearDown();
    }

    /**
     * @param  list<array<string, mixed>>  $systems
     */
    private function writeSetup(array $systems): void
    {
        File::put($this->path, json_encode(['format' => 1, 'exported_at' => '2026-11-28T00:00:00+08:00', 'systems' => $systems]));
    }

    /**
     * @param  list<array<string, mixed>>  $roles
     * @param  list<array<string, mixed>>  $access
     * @return array<string, mixed>
     */
    private function system(int $id, string $shortName, array $roles, array $access = [], ?string $office = null): array
    {
        return [
            'id' => $id, 'name' => "{$shortName} System", 'short_name' => $shortName, 'description' => null,
            'icon' => 'home', 'url' => "http://localhost/{$shortName}/sso", 'feed_url' => null, 'category' => 'records',
            'external' => true, 'featured' => false, 'status' => 'active', 'visibility' => 'authenticated',
            'requires_access' => true, 'sort_order' => $id,
            'office' => $office ? ['code' => $office, 'name' => $office] : null,
            'listed_offices' => [], 'listed_committees' => [],
            'roles' => $roles, 'access' => $access,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function role(int $id, string $name, ?string $code): array
    {
        return ['id' => $id, 'name' => $name, 'code' => $code, 'description' => null, 'launch_url' => null, 'status' => 'active', 'sort_order' => 0];
    }

    private function grant(User $user, Application $system, string $roleName, ?string $code = null): ApplicationAccess
    {
        $role = ApplicationRole::factory()->for($system)->create(['name' => $roleName, 'code' => $code]);

        return ApplicationAccess::factory()->forRole($role)->for($user)->create();
    }

    public function test_export_saves_systems_roles_and_direct_access_but_no_feed_keys_or_designation_access(): void
    {
        $office = OrganizationalUnit::factory()->create(['code' => 'HRD']);
        $tims = Application::factory()->create(['short_name' => 'TIMS', 'organizational_unit_id' => $office->id, 'feed_key' => 'secret-key']);
        $this->grant(User::factory()->create(['username' => 'alice']), $tims, 'Admin', 'admin');
        $this->grant(User::factory()->create(['username' => 'chief']), $tims, 'Management', 'management')
            ->forceFill(['via_designation' => true])->save();

        $this->artisan('imis:export-systems', ['path' => $this->path])->assertSuccessful();

        $system = collect(json_decode(File::get($this->path), true)['systems'])->firstWhere('short_name', 'TIMS');
        $this->assertSame('HRD', $system['office']['code']);
        $this->assertArrayNotHasKey('feed_key', $system);
        $this->assertSame(['admin', 'management'], array_column($system['roles'], 'code'));
        $this->assertSame([['username' => 'alice', 'role' => 'admin', 'granted_by' => null]], $system['access']);
    }

    public function test_export_omits_database_password(): void
    {
        $tims = Application::factory()->create(['short_name' => 'TIMS', 'database_name' => 'csc_tims', 'database_username' => 'tims']);
        $tims->setDatabasePassword('s3cret');
        $tims->save();

        $this->artisan('imis:export-systems', ['path' => $this->path])->assertSuccessful();

        $system = collect(json_decode(File::get($this->path), true)['systems'])->firstWhere('short_name', 'TIMS');
        $this->assertSame('csc_tims', $system['database_name']);
        $this->assertSame('tims', $system['database_username']);
        $this->assertArrayNotHasKey('database_password', $system);
        $this->assertStringNotContainsString('s3cret', File::get($this->path));
    }

    public function test_apply_makes_systems_roles_and_access_match_the_file_with_its_ids(): void
    {
        $alice = User::factory()->create(['username' => 'alice']);
        $bob = User::factory()->create(['username' => 'bob']);
        $retired = Application::factory()->create(['short_name' => 'LDMS']);
        $this->grant($alice, $retired, 'User');
        $eris = Application::factory()->create(['short_name' => 'ERIS']);
        $legacyUser = $this->grant($alice, $eris, 'User')->role;
        OrganizationalUnit::factory()->create(['code' => 'ESD']);
        $this->writeSetup([
            $this->system(1, 'ERIS', [$this->role(1, 'Admin', 'admin'), $this->role(2, 'Encoder', 'encoder')], [
                ['username' => 'alice', 'role' => 'encoder', 'granted_by' => null],
                ['username' => 'bob', 'role' => 'admin', 'granted_by' => 'alice'],
            ]),
            $this->system(2, 'TIMS', [$this->role(3, 'Admin', 'admin')], [], 'ESD'),
        ]);

        $this->artisan('imis:import-systems', ['path' => $this->path, '--apply' => true])->assertSuccessful();

        $this->assertSame(['ERIS', 'TIMS'], Application::query()->orderBy('id')->pluck('short_name')->all());
        $this->assertSame(1, Application::query()->where('short_name', 'ERIS')->value('id'));
        $this->assertSame('ESD', Application::query()->find(2)->organizationalUnit->code);
        $this->assertSame([1 => 'Admin', 2 => 'Encoder', 3 => 'Admin'], ApplicationRole::query()->orderBy('id')->pluck('name', 'id')->all());
        $this->assertModelMissing($legacyUser);
        $this->assertDatabaseHas('application_access', ['application_id' => 1, 'user_id' => $alice->id, 'application_role_id' => 2]);
        $this->assertDatabaseHas('application_access', ['application_id' => 1, 'user_id' => $bob->id, 'application_role_id' => 1, 'granted_by' => $alice->id]);
        $this->assertDatabaseCount('application_access', 2);
    }

    public function test_without_apply_only_reports_and_changes_nothing(): void
    {
        $eris = Application::factory()->create(['short_name' => 'ERIS']);
        $this->writeSetup([$this->system(5, 'TIMS', [$this->role(9, 'Admin', 'admin')])]);

        $this->artisan('imis:import-systems', ['path' => $this->path])
            ->expectsOutputToContain('Nothing was changed')
            ->assertSuccessful();

        $this->assertModelExists($eris);
        $this->assertDatabaseMissing('applications', ['short_name' => 'TIMS']);
    }

    public function test_access_through_an_office_designation_is_kept(): void
    {
        $chief = User::factory()->create(['username' => 'chief']);
        $tims = Application::factory()->create(['short_name' => 'TIMS']);
        $designated = $this->grant($chief, $tims, 'Management', 'management');
        $designated->forceFill(['via_designation' => true])->save();
        $this->writeSetup([$this->system($tims->id, 'TIMS', [$this->role($designated->application_role_id, 'Management', 'management')])]);

        $this->artisan('imis:import-systems', ['path' => $this->path, '--apply' => true])->assertSuccessful();

        $this->assertModelExists($designated);
    }

    public function test_access_for_an_unknown_username_is_skipped_with_a_warning(): void
    {
        $this->writeSetup([$this->system(1, 'TIMS', [$this->role(1, 'Admin', 'admin')], [
            ['username' => 'nobody', 'role' => 'admin', 'granted_by' => null],
        ])]);

        $this->artisan('imis:import-systems', ['path' => $this->path, '--apply' => true])
            ->expectsOutputToContain('TIMS: skipped nobody (no account with that username).')
            ->assertSuccessful();

        $this->assertDatabaseHas('applications', ['id' => 1, 'short_name' => 'TIMS']);
        $this->assertDatabaseCount('application_access', 0);
    }

    public function test_rejects_a_file_that_is_not_a_system_setup(): void
    {
        $eris = Application::factory()->create(['short_name' => 'ERIS']);
        File::put($this->path, json_encode(['systems' => []]));

        $this->artisan('imis:import-systems', ['path' => $this->path, '--apply' => true])
            ->expectsOutputToContain('This is not a system setup file')
            ->assertFailed();

        $this->assertModelExists($eris);
    }
}
