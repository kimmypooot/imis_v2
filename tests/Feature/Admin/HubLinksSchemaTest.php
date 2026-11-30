<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\HubLinkNameOverride;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HubLinksSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_password_is_encrypted_at_rest(): void
    {
        $application = Application::factory()->create();
        $application->setDatabasePassword('s3cret');
        $application->save();

        $this->assertNotSame('s3cret', DB::table('applications')->where('id', $application->id)->value('database_password'));
        $this->assertSame('s3cret', $application->fresh()->database_password);
        $this->assertArrayNotHasKey('database_password', $application->fresh()->toArray());
    }

    public function test_default_name_overrides_are_seeded(): void
    {
        $this->assertSame('dddelosreyes', HubLinkNameOverride::asMap()['Don Mark D. Delos Reyes'] ?? null);
        $this->assertSame('mtduzon', HubLinkNameOverride::asMap()['Ma. Desiree D. Duzon-Lampaya'] ?? null);
    }

    public function test_hub_links_sync_permission_exists(): void
    {
        $this->assertTrue(DB::table('permissions')->where('name', 'hub_links.sync')->exists());
    }
}
