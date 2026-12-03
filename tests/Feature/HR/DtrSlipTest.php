<?php

namespace Tests\Feature\HR;

use App\Models\BiometricImport;
use App\Models\BiometricPunch;
use App\Models\DtrSlip;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\HR\Dtr\DailyTimeRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * ROO No. 299, s. 2026 (item 2): OBAS and pass slips are filed before the
 * business, signed by hand and attached to the DTR, which HRD verify. Official
 * business is time rendered: it is not late, not undertime and never charged
 * to leave credits.
 */
class DtrSlipTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-01 09:00:00');
        $this->supervisor = User::factory()->create(['position' => 'Chief Personnel Specialist']);
        $this->employee = Employee::factory()->create(['biometric_id' => '906', 'immediate_supervisor_id' => $this->supervisor->id]);
        $flexible = WorkSchedule::query()->where('name', 'like', 'Regular Flexible%')->firstOrFail();
        EmployeeWorkSchedule::factory()->create(['employee_id' => $this->employee->id, 'work_schedule_id' => $flexible->id, 'valid_from' => '2026-01-01']);
    }

    public function test_an_obas_is_filed_with_a_control_number_and_the_supervisor_as_approver(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas())->assertRedirect()->assertSessionHasNoErrors();

        $slip = DtrSlip::query()->sole();
        $this->assertSame('OB-2026-'.str_pad((string) $slip->id, 5, '0', STR_PAD_LEFT), $slip->control_number);
        $this->assertSame([DtrSlip::OBAS, true, $this->supervisor->name], [$slip->type, $slip->is_official, $slip->approver['name']]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'dtr_slip.filed']);
    }

    public function test_filing_rules(): void
    {
        $user = $this->employee->user;

        // Before the business, not after it.
        $this->actingAs($user)->post('/my/slips', $this->obas(['date_from' => '2026-05-30']))->assertSessionHasErrors('date_from');
        $this->actingAs($user)->post('/my/slips', $this->obas(['time_from' => '13:00', 'time_to' => '10:00']))->assertSessionHasErrors('time_to');
        $this->actingAs($user)->post('/my/slips', $this->obas(['purpose' => '']))->assertSessionHasErrors('purpose');
        // A pass slip names where you are going; an OBAS does not need to.
        $this->actingAs($user)->post('/my/slips', $this->obas(['type' => 'pass_slip']))->assertSessionHasErrors('destination');
        $this->actingAs($user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank', 'reason_kind' => 'personal']))->assertSessionHasNoErrors();
        $this->assertSame('PS-2026-', substr((string) DtrSlip::query()->sole()->control_number, 0, 8));

        // The employee must say whether it is official business or personal, and that is what the slip records.
        $this->actingAs($user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank']))->assertSessionHasErrors('reason_kind');
        $this->actingAs($user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank', 'reason_kind' => 'maybe']))->assertSessionHasErrors('reason_kind');
        $this->actingAs($user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank', 'reason_kind' => 'official']))->assertSessionHasNoErrors();
        $this->assertSame([false, true], DtrSlip::query()->orderBy('id')->pluck('is_official')->all());
    }

    public function test_official_business_before_the_first_punch_is_not_late_and_shows_to_verify(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['date_from' => '2026-06-15', 'time_from' => '08:00', 'time_to' => '13:00']))->assertSessionHasNoErrors();
        $this->punch('2026-06-15', '13:00', '17:00');
        $this->travelTo('2026-06-20 09:00:00');

        $row = $this->day('2026-06-15');
        $this->assertSame(['present', 480, 0], [$row['status'], $row['minutes'], $row['late_minutes']]);
        $this->assertSame('Official business 08:00–13:00', $row['remark']);
        $this->assertContains('slip_unverified', $row['flags']);

        // Without it, the same punches are late by the 4 hours before 13:00, less the lunch hour.
        DtrSlip::query()->update(['status' => DtrSlip::CANCELLED]);
        $row = $this->day('2026-06-15');
        $this->assertSame(['late', 180], [$row['status'], $row['late_minutes']]);
    }

    public function test_an_obas_with_no_punches_is_the_day_and_a_personal_pass_slip_is_not_credited(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['date_from' => '2026-06-16', 'time_from' => '08:00', 'time_to' => '17:00']))->assertSessionHasNoErrors();
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank', 'reason_kind' => 'personal', 'date_from' => '2026-06-17', 'time_from' => '08:00', 'time_to' => '17:00']))->assertSessionHasNoErrors();
        $this->travelTo('2026-06-20 09:00:00');

        $this->assertSame(['present', 480], [$this->day('2026-06-16')['status'], $this->day('2026-06-16')['minutes']]);
        $this->assertSame(['absent', 0], [$this->day('2026-06-17')['status'], $this->day('2026-06-17')['minutes']]);
    }

    public function test_a_personal_pass_slip_is_deducted_from_the_guards_times_except_the_lunch_hour(): void
    {
        $hrd = $this->userWith(['dtr.manage']);
        foreach ([['2026-06-15', '14:00', '15:00'], ['2026-06-16', '12:00', '13:00'], ['2026-06-17', '11:30', '13:30']] as [$date, $from, $to]) {
            $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank', 'reason_kind' => 'personal', 'date_from' => $date, 'time_from' => $from, 'time_to' => $to]))->assertSessionHasNoErrors();
            $this->punch($date, '08:00', '17:00');
        }
        $this->travelTo('2026-06-20 09:00:00');
        $slips = DtrSlip::query()->orderBy('id')->get();
        // Jumping ahead in time would otherwise end the signed-in session as idle.
        $this->flushSession();

        // The time the employee typed is only a reference: until the guard's times are recorded, nothing is deducted.
        $row = $this->day('2026-06-15');
        $this->assertSame(['present', 0], [$row['status'], $row['undertime_minutes']]);
        $this->assertContains('guard_time_pending', $row['flags']);

        // The guard wrote 14:10 out and 15:20 in: 70 minutes, not the 60 filed.
        $this->actingAs($hrd)->post("/admin/hr/dtr/slips/{$slips[0]->id}/guard", ['actual_time_out' => '14:10', 'actual_time_in' => '15:20'])->assertSessionHasNoErrors();
        $row = $this->day('2026-06-15');
        $this->assertSame(['undertime', 410, 70, 'Personal pass slip'], [$row['status'], $row['minutes'], $row['undertime_minutes'], $row['remark']]);
        $this->assertNotContains('slip_unverified', $row['flags']);
        $this->assertNotNull($slips[0]->fresh()->verified_at);

        // 12:05 to 13:10: the five minutes in the lunch hour are not deducted, only 13:00 to 13:10.
        $this->actingAs($hrd)->post("/admin/hr/dtr/slips/{$slips[1]->id}/guard", ['actual_time_out' => '12:05', 'actual_time_in' => '13:10'])->assertSessionHasNoErrors();
        $this->assertSame(10, $this->day('2026-06-16')['undertime_minutes']);

        // Entirely in the lunch hour: nothing. Half an hour either side: only the 60 minutes outside it.
        $this->actingAs($hrd)->post("/admin/hr/dtr/slips/{$slips[2]->id}/guard", ['actual_time_out' => '11:30', 'actual_time_in' => '13:30'])->assertSessionHasNoErrors();
        $this->assertSame(60, $this->day('2026-06-17')['undertime_minutes']);

        // An official-business pass slip is not deducted.
        DtrSlip::query()->update(['is_official' => true]);
        $this->assertSame(0, $this->day('2026-06-15')['undertime_minutes']);
    }

    public function test_only_hrd_record_the_guards_times_and_they_must_make_sense(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['type' => 'pass_slip', 'destination' => 'Bank', 'reason_kind' => 'personal', 'date_to' => '2026-06-05']))->assertSessionHasNoErrors();
        $slip = DtrSlip::query()->sole();
        $hrd = $this->userWith(['dtr.manage']);

        // A pass slip is for one day, whatever end date was sent.
        $this->assertTrue($slip->date_from->equalTo($slip->date_to));

        $this->actingAs($this->employee->user)->post("/admin/hr/dtr/slips/{$slip->id}/guard", ['actual_time_out' => '14:00', 'actual_time_in' => '15:00'])->assertForbidden();
        $this->actingAs($hrd)->post("/admin/hr/dtr/slips/{$slip->id}/guard", ['actual_time_out' => '15:00', 'actual_time_in' => '14:00'])->assertSessionHasErrors('actual_time_in');
        $this->actingAs($hrd)->post("/admin/hr/dtr/slips/{$slip->id}/guard", ['actual_time_out' => '14:00'])->assertSessionHasErrors('actual_time_in');
        $this->assertNull($slip->fresh()->verified_at);

        // A pass slip is not verified in bulk without the guard's times; an OBAS is.
        $this->actingAs($hrd)->post('/admin/hr/dtr/slips/verify', ['ids' => [$slip->id]]);
        $this->assertNull($slip->fresh()->verified_at);
    }

    public function test_hrd_verifies_and_the_employee_cannot(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['date_from' => '2026-06-15']))->assertSessionHasNoErrors();
        $slip = DtrSlip::query()->sole();
        $hrd = $this->userWith(['dtr.manage']);

        $this->actingAs($this->employee->user)->post('/admin/hr/dtr/slips/verify', ['ids' => [$slip->id]])->assertForbidden();

        $this->actingAs($hrd)->post('/admin/hr/dtr/slips/verify', ['ids' => [$slip->id]])->assertSessionHasNoErrors();
        $this->assertNotNull($slip->fresh()->verified_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'dtr_slip.verified']);

        $this->travelTo('2026-06-20 09:00:00');
        $this->punch('2026-06-15', '13:00', '17:00');
        $this->assertNotContains('slip_unverified', $this->day('2026-06-15')['flags']);

        // Verified, it can no longer be cancelled.
        $this->flushSession();
        $this->actingAs($this->employee->user)->post("/my/slips/{$slip->id}/cancel")->assertSessionHasErrors('status');
        $this->assertSame(DtrSlip::FILED, $slip->fresh()->status);
    }

    public function test_an_unverified_slip_can_be_cancelled_by_its_owner_only(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas())->assertSessionHasNoErrors();
        $slip = DtrSlip::query()->sole();

        $this->actingAs(User::factory()->create())->post("/my/slips/{$slip->id}/cancel")->assertForbidden();
        $this->actingAs($this->employee->user)->post("/my/slips/{$slip->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(DtrSlip::CANCELLED, $slip->fresh()->status);
    }

    public function test_the_slip_prints_for_its_owner_and_hrd_and_the_qr_page_shows_no_purpose(): void
    {
        $this->actingAs($this->employee->user)->post('/my/slips', $this->obas(['purpose' => 'Secret errand']))->assertSessionHasNoErrors();
        $slip = DtrSlip::query()->sole();

        $this->actingAs($this->employee->user)->get("/slips/{$slip->id}/form")
            ->assertInertia(fn (Assert $page) => $page->component('HR/DtrSlipPrint')
                ->where('slip.control_number', $slip->control_number)
                ->where('slip.purpose', 'SECRET ERRAND')
                ->where('slip.approver_name', strtoupper($this->supervisor->name)));
        $this->actingAs($this->userWith(['dtr.view']))->get("/slips/{$slip->id}/form")->assertOk();
        $this->actingAs(User::factory()->create())->get("/slips/{$slip->id}/form")->assertForbidden();

        $this->flushSession();
        $this->get("/slips/verify/{$slip->verify_code}")
            ->assertInertia(fn (Assert $page) => $page->component('DtrSlipVerify')->where('state', 'valid')->where('control_number', $slip->control_number)->missing('purpose'));
        $this->get('/slips/verify/nothing')->assertInertia(fn (Assert $page) => $page->where('state', 'not_found'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function obas(array $overrides = []): array
    {
        return ['type' => 'obas', 'date_from' => '2026-06-02', 'time_from' => '09:00', 'time_to' => '12:00', 'purpose' => 'Request for quotation', ...$overrides];
    }

    /**
     * @return array<string, mixed>
     */
    private function day(string $date): array
    {
        return app(DailyTimeRecord::class)->build($this->employee, Carbon::parse($date), Carbon::parse($date))['days']->first();
    }

    private function punch(string $date, string $in, string $out): void
    {
        $import = BiometricImport::factory()->create();

        foreach ([$in, $out] as $time) {
            BiometricPunch::query()->create(['biometric_id' => '906', 'punched_at' => "{$date} {$time}:00", 'biometric_import_id' => $import->id]);
        }
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        }
        $user->roles()->attach($role);

        return $user;
    }
}
