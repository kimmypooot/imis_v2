<?php

namespace Tests\Feature\HR;

use App\Models\Employee;
use App\Models\PlantillaItem;
use App\Models\Position;
use App\Models\User;
use App\Support\HR\PositionTitles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The migration that renames the Human Resource Specialist positions to
 * Personnel Specialist, the former title kept in parentheses.
 */
class PersonnelSpecialistRenameTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2027_05_05_090000_rename_human_resource_specialist_to_personnel_specialist.php'))->up();
    }

    public function test_every_rank_is_renamed_with_the_former_title_in_parentheses_once(): void
    {
        $titles = [
            'Human Resource Specialist I' => 'Personnel Specialist I (Human Resource Specialist I)',
            'Human Resource Specialist II' => 'Personnel Specialist II (Human Resource Specialist II)',
            'Senior Human Resource Specialist' => 'Senior Personnel Specialist (Senior Human Resource Specialist)',
            'Supervising Human Resource Specialist' => 'Supervising Personnel Specialist (Supervising Human Resource Specialist)',
            'Chief Human Resource Specialist' => 'Chief Personnel Specialist (Chief Human Resource Specialist)',
        ];
        foreach (array_keys($titles) as $title) {
            Position::query()->create(['title' => $title]);
        }
        $item = PlantillaItem::query()->create(['position_title' => 'Chief Human Resource Specialist']);
        $user = User::factory()->create(['position' => 'Senior Human Resource Specialist']);
        $other = User::factory()->create(['position' => 'Attorney V']);

        $this->migrate();
        $this->migrate();

        $this->assertEqualsCanonicalizing(array_values($titles), Position::query()->pluck('title')->all());
        $this->assertSame('Chief Personnel Specialist (Chief Human Resource Specialist)', $item->fresh()->position_title);
        $this->assertSame('Senior Personnel Specialist (Senior Human Resource Specialist)', $user->fresh()->position);
        $this->assertSame('Attorney V', $other->fresh()->position);
    }

    public function test_leave_shows_a_title_without_its_former_title(): void
    {
        $this->assertSame('Senior Personnel Specialist', PositionTitles::withoutFormer('Senior Personnel Specialist (Senior Human Resource Specialist)'));
        $this->assertSame('Director IV', PositionTitles::withoutFormer('Director IV'));
        $this->assertNull(PositionTitles::withoutFormer(null));
    }

    public function test_csc_work_experience_is_renamed_in_its_own_case_and_other_agencies_keep_theirs(): void
    {
        $employee = Employee::factory()->create();
        $row = fn (string $title, string $agency) => DB::table('pds_work_experiences')->insertGetId([
            'employee_id' => $employee->id, 'position_title' => $title, 'agency' => $agency, 'date_from' => '2020-01-01',
        ]);
        $csc = $row('HUMAN RESOURCE SPECIALIST I', 'CIVIL SERVICE COMMISSION RO VIII');
        $elsewhere = $row('Human Resource Specialist I', 'Department of Education');

        $this->migrate();

        $this->assertSame('PERSONNEL SPECIALIST I (HUMAN RESOURCE SPECIALIST I)', DB::table('pds_work_experiences')->where('id', $csc)->value('position_title'));
        $this->assertSame('Human Resource Specialist I', DB::table('pds_work_experiences')->where('id', $elsewhere)->value('position_title'));
    }
}
