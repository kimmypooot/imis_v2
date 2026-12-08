<?php

namespace Tests\Feature\HR;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecruitmentEmployeeListApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_active_employees_to_the_portal_only(): void
    {
        config(['recruitment.api_token' => 'secret-token']);
        $active = User::factory()->create(['status' => UserStatus::Active]);
        $gone = User::factory()->create(['status' => UserStatus::Inactive]);

        $this->getJson('/api/v1/recruitment/employees')->assertUnauthorized();

        $emails = collect($this->withToken('secret-token')->getJson('/api/v1/recruitment/employees')->assertOk()->json('data'))->pluck('email');

        $this->assertTrue($emails->contains($active->email));
        $this->assertFalse($emails->contains($gone->email));
        $this->withToken('secret-token')->getJson('/api/v1/recruitment/employees')->assertJsonStructure(['data' => [['name', 'email', 'position', 'photo_url']]]);
    }
}
