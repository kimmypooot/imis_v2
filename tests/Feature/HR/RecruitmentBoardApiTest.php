<?php

namespace Tests\Feature\HR;

use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Recruitment Portal's read of the HRMPSB committee and the office heads. */
class RecruitmentBoardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['recruitment.api_token' => 'secret-token', 'recruitment.committee' => 'HRMPSB']);
    }

    public function test_the_endpoint_needs_the_shared_token(): void
    {
        $this->getJson('/api/v1/recruitment/board')->assertUnauthorized();
    }

    public function test_it_sends_current_members_with_positions_and_office_heads(): void
    {
        $committee = Committee::factory()->create(['short_name' => 'HRMPSB', 'status' => 'active']);
        $chair = User::factory()->create(['status' => 'active']);
        CommitteeMember::factory()->create(['committee_id' => $committee->id, 'user_id' => $chair->id, 'position' => 'Chairperson', 'status' => 'active', 'effective_from' => null, 'effective_until' => null]);
        CommitteeMember::factory()->create(['committee_id' => $committee->id, 'status' => 'active', 'effective_from' => null, 'effective_until' => now()->subDay()]);

        $unit = OrganizationalUnit::factory()->create(['code' => 'LFO-I', 'unit_type' => 'field_office']);
        $head = User::factory()->create(['status' => 'active', 'position' => 'Director II', 'organizational_unit_id' => $unit->id]);

        $data = $this->withToken('secret-token')->getJson('/api/v1/recruitment/board')->assertOk()->json('data');

        $this->assertCount(1, $data['members']);
        $this->assertArrayHasKey('photo_url', $data['members'][0]);
        $this->assertSame([$chair->id, 'Chairperson', $chair->email, null], [$data['members'][0]['id'], $data['members'][0]['position'], $data['members'][0]['email'], $data['members'][0]['role_code']]);
        $this->assertSame([['LFO-I', $head->id]], array_map(fn (array $row) => [$row['office_code'], $row['id']], $data['heads']));
    }
}
