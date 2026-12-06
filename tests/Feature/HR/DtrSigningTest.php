<?php

namespace Tests\Feature\HR;

use App\Models\AuditLog;
use App\Models\DtrAdjustment;
use App\Models\DtrSignature;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings\SettingRegistry;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * An employee signs a finished DTR sheet; the signature image is served
 * only to the employee and to HR.
 */
class DtrSigningTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // Off by default (COA wants wet signatures); these tests cover it for when the policy changes.
        $this->allowESignature(true);
        Storage::disk('local')->put('signatures/mine.png', 'png');
        $this->employee = Employee::factory()->create();
        $this->employee->user->forceFill(['signature_path' => 'signatures/mine.png'])->save();
    }

    public function test_an_employee_signs_a_finished_sheet_by_certifying_it_and_it_is_audited(): void
    {
        $this->actingAs($this->employee->user)
            ->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $signature = DtrSignature::query()->sole();
        $this->assertSame([$this->employee->id, '2026-10-01', '2026-10-31'], [$signature->employee_id, $signature->period_from->toDateString(), $signature->period_to->toDateString()]);
        $this->assertSame(1, AuditLog::query()->where('event', 'dtr.signed')->count());
    }

    public function test_a_generated_dtr_cannot_be_generated_again_or_have_entries_added(): void
    {
        // Early November: October is still open to the employee's own entries.
        $this->travelTo('2026-11-10 09:00:00');

        $post = ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true];
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', $post)->assertSessionHasNoErrors();

        $this->actingAs($this->employee->user)->post('/my/dtr/sign', $post)->assertSessionHasErrors('to');
        $this->assertSame(1, DtrSignature::query()->count());

        $this->actingAs($this->employee->user)->post('/my/dtr/adjustments', [
            'entries' => [['date' => '2026-10-09', 'time_in' => '08:00', 'time_out' => '17:00', 'remark' => 'Missed punch']],
            'certify' => true,
        ])->assertSessionHasErrors('entries');
        $this->assertSame(0, DtrAdjustment::query()->count());
    }

    public function test_after_hrd_changes_a_generated_dtr_the_employee_generates_it_again_but_still_cannot_enter_times(): void
    {
        // Early November: October is still open to the employee's own entries.
        $this->travelTo('2026-11-10 09:00:00');

        $post = ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true];
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', $post)->assertSessionHasNoErrors();

        DtrAdjustment::factory()->create(['employee_id' => $this->employee->id, 'date' => '2026-10-09', 'kind' => 'times', 'time_in' => '08:00:00', 'time_out' => '17:00:00']);
        $this->actingAs($this->employee->user)->get('/my/dtr/print?from=2026-10-01&to=2026-10-31')
            ->assertInertia(fn (Assert $page) => $page->where('sheet.signature.status', 'changed'));

        $this->actingAs($this->employee->user)->post('/my/dtr/adjustments', [
            'entries' => [['date' => '2026-10-12', 'time_in' => '08:00', 'time_out' => '17:00', 'remark' => 'Missed punch']],
            'certify' => true,
        ])->assertSessionHasErrors('entries');

        $this->actingAs($this->employee->user)->post('/my/dtr/sign', $post)->assertSessionHasNoErrors();
        $this->assertSame(2, DtrSignature::query()->count());
    }

    public function test_hrd_can_unlock_a_generated_dtr_with_a_reason_and_the_employee_corrects_and_generates_again(): void
    {
        // Early November: October is still open to the employee's own entries.
        $this->travelTo('2026-11-10 09:00:00');

        $post = ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true];
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', $post)->assertSessionHasNoErrors();
        $hrd = $this->userWith(['dtr.manage']);

        $this->actingAs($hrd)->post("/admin/hr/employees/{$this->employee->id}/dtr/unlock", ['from' => '2026-10-01', 'to' => '2026-10-31', 'reason' => 'A missed punch on October 9'])
            ->assertSessionHasNoErrors();

        $unlocked = DtrSignature::query()->sole();
        $this->assertNotNull($unlocked->superseded_at);
        $this->assertSame([$hrd->id, 'A missed punch on October 9'], [$unlocked->unlocked_by, $unlocked->unlock_reason]);
        $this->assertSame(1, AuditLog::query()->where('event', 'dtr.unlocked')->count());
        $this->assertSame(1, $this->employee->user->notifications()->count());

        $this->actingAs($this->employee->user)->post('/my/dtr/adjustments', [
            'entries' => [['date' => '2026-10-09', 'time_in' => '08:00', 'time_out' => '17:00', 'remark' => 'Missed punch']],
            'certify' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', $post)->assertSessionHasNoErrors();
        $this->assertSame(2, DtrSignature::query()->count());
    }

    public function test_unlocking_needs_a_reason_the_manage_permission_and_a_generated_dtr(): void
    {
        $post = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $url = "/admin/hr/employees/{$this->employee->id}/dtr/unlock";
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', [...$post, 'certify' => true]);

        $this->actingAs($this->userWith(['dtr.view']))->post($url, [...$post, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->userWith(['dtr.manage']))->post($url, $post)->assertSessionHasErrors('reason');
        $this->assertNull(DtrSignature::query()->sole()->superseded_at);

        $this->actingAs($this->userWith(['dtr.manage']))->post($url, [...$post, 'reason' => 'ok'])->assertSessionHasNoErrors();
        $this->actingAs($this->userWith(['dtr.manage']))->post($url, [...$post, 'reason' => 'again'])->assertSessionHasErrors('from');
    }

    public function test_a_sheet_can_be_generated_without_the_e_signature(): void
    {
        $this->employee->user->forceFill(['signature_path' => null])->save();

        $this->actingAs($this->employee->user)
            ->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true, 'use_signature' => false])
            ->assertSessionHasNoErrors();

        $signature = DtrSignature::query()->sole();
        $this->assertNotEmpty($signature->code);
        $this->assertNull($signature->signature_path);
    }

    public function test_an_uncertified_sheet_signs_nothing(): void
    {
        $this->actingAs($this->employee->user)
            ->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => false])
            ->assertSessionHasErrors('certify');

        $this->assertSame(0, DtrSignature::query()->count());
    }

    public function test_a_sheet_that_has_not_finished_cannot_be_signed(): void
    {
        $this->actingAs($this->employee->user)
            ->post('/my/dtr/sign', ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString(), 'certify' => true])
            ->assertSessionHasErrors('to');

        $this->assertSame(0, DtrSignature::query()->count());
    }

    public function test_without_a_saved_signature_nothing_is_signed(): void
    {
        $this->employee->user->forceFill(['signature_path' => null])->save();

        $this->actingAs($this->employee->user)
            ->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true])
            ->assertSessionHasErrors('signature');
    }

    public function test_the_e_signature_is_off_by_default_so_the_form_has_a_code_but_no_signature_image(): void
    {
        $this->allowESignature(false);

        $this->actingAs($this->employee->user)->get('/my/dtr?month=2026-10')
            ->assertInertia(fn (Assert $page) => $page->where('esignatureAllowed', false)->where('hasSignature', false));

        // Asking for the signature anyway still generates the DTR, without the image.
        $this->actingAs($this->employee->user)
            ->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true, 'use_signature' => true])
            ->assertSessionDoesntHaveErrors();

        $signature = DtrSignature::query()->sole();
        $this->assertNull($signature->signature_path);

        $this->actingAs($this->employee->user)->get('/my/dtr/print?from=2026-10-01&to=2026-10-31')
            ->assertInertia(fn (Assert $page) => $page->where('sheet.signature.code', $signature->code)->where('sheet.signature.image_url', null));
    }

    public function test_a_user_without_an_employee_record_cannot_sign(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true])
            ->assertNotFound();
    }

    public function test_sheets_carry_the_signature_and_its_status(): void
    {
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true]);
        $code = DtrSignature::query()->sole()->code;

        $this->actingAs($this->employee->user)->get('/my/dtr?month=2026-10')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sheets.0.signature.code', $code)
                ->where('sheets.0.signature.status', 'valid')
                ->has('sheets.0.signature.image_url')
                ->has('sheets.0.signature.signed_at'));

        DtrAdjustment::factory()->create(['employee_id' => $this->employee->id, 'date' => '2026-10-05', 'kind' => 'credit', 'remark' => 'Event']);

        $this->actingAs($this->employee->user)->get('/my/dtr?month=2026-10')
            ->assertInertia(fn (Assert $page) => $page->where('sheets.0.signature.status', 'changed'));
    }

    public function test_an_unsigned_sheet_has_no_signature_and_the_page_knows_whether_you_have_one_saved(): void
    {
        $this->actingAs($this->employee->user)->get('/my/dtr?month=2026-10')
            ->assertInertia(fn (Assert $page) => $page->where('sheets.0.signature', null)->where('hasSignature', true));

        $this->employee->user->forceFill(['signature_path' => null])->save();

        $this->actingAs($this->employee->user)->get('/my/dtr?month=2026-10')
            ->assertInertia(fn (Assert $page) => $page->where('hasSignature', false));
    }

    public function test_the_print_carries_the_signature_and_the_validation_link(): void
    {
        config(['app.url' => 'https://imis.example.ph']);
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true]);
        $signature = DtrSignature::query()->sole();

        $this->actingAs($this->employee->user)->get('/my/dtr/print?from=2026-10-01&to=2026-10-31')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sheet.signature.code', $signature->code)
                ->where('sheet.signature.status', 'valid')
                ->where('sheet.signature.verify_url', 'https://imis.example.ph/dtr/verify/'.$signature->code)
                ->where('sheet.signature.image_url', url("/dtr/signatures/{$signature->id}/image")));

        $this->actingAs($this->userWith(['dtr.view']))->get("/admin/hr/employees/{$this->employee->id}/dtr/print?from=2026-10-01&to=2026-10-31")
            ->assertInertia(fn (Assert $page) => $page->where('sheet.signature.code', $signature->code));
    }

    public function test_a_print_after_an_adjustment_says_the_sheet_changed(): void
    {
        $this->actingAs($this->employee->user)->post('/my/dtr/sign', ['from' => '2026-10-01', 'to' => '2026-10-31', 'certify' => true]);
        DtrAdjustment::factory()->create(['employee_id' => $this->employee->id, 'date' => '2026-10-05', 'kind' => 'credit', 'remark' => 'Event']);

        $this->actingAs($this->employee->user)->get('/my/dtr/print?from=2026-10-01&to=2026-10-31')
            ->assertInertia(fn (Assert $page) => $page->where('sheet.signature.status', 'changed'));
    }

    public function test_the_print_is_a_single_dtr_unless_a_double_one_is_asked_for(): void
    {
        $query = 'from=2026-10-01&to=2026-10-31';
        $hr = $this->userWith(['dtr.view']);

        $this->actingAs($this->employee->user)->get("/my/dtr/print?{$query}")->assertInertia(fn (Assert $page) => $page->where('layout', 'single'));
        $this->actingAs($this->employee->user)->get("/my/dtr/print?{$query}&layout=double")->assertInertia(fn (Assert $page) => $page->where('layout', 'double'));
        $this->actingAs($this->employee->user)->get("/my/dtr/print?{$query}&layout=triple")->assertInertia(fn (Assert $page) => $page->where('layout', 'single'));

        $this->actingAs($hr)->get("/admin/hr/employees/{$this->employee->id}/dtr/print?{$query}&layout=double")
            ->assertInertia(fn (Assert $page) => $page->where('layout', 'double'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'dtr.printed']);
    }

    public function test_an_unsigned_print_has_no_signature(): void
    {
        $this->actingAs($this->employee->user)->get('/my/dtr/print?from=2026-10-01&to=2026-10-31')
            ->assertInertia(fn (Assert $page) => $page->where('sheet.signature', null));
    }

    public function test_the_signature_image_goes_to_the_owner_and_to_hr_only(): void
    {
        $signature = DtrSignature::factory()->create(['employee_id' => $this->employee->id, 'signature_path' => 'signatures/mine.png']);
        $url = "/dtr/signatures/{$signature->id}/image";

        $this->actingAs($this->employee->user)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->userWith(['dtr.view']))->get($url)->assertOk();
        $this->actingAs(Employee::factory()->create()->user)->get($url)->assertForbidden();
    }

    public function test_a_missing_signature_file_is_a_404(): void
    {
        $signature = DtrSignature::factory()->create(['employee_id' => $this->employee->id, 'signature_path' => null]);

        $this->actingAs($this->employee->user)->get("/dtr/signatures/{$signature->id}/image")->assertNotFound();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function allowESignature(bool $allowed): void
    {
        SettingRegistry::sync();
        Setting::query()->where('key', 'dtr_esignature')->update(['value' => $allowed ? '1' : '0']);
        Settings::flush();
    }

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
