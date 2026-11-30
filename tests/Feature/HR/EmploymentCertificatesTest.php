<?php

namespace Tests\Feature\HR;

use App\Enums\EmployeeDocumentType;
use App\Models\AuditLog;
use App\Models\CompensationItem;
use App\Models\Employee;
use App\Models\EmploymentCertificate;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\PlantillaAppointment;
use App\Models\PlantillaItem;
use App\Models\Role;
use App\Models\SalarySchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Certificates of Employment with the annual gross compensation: filled in
 * from the plantilla, the salary schedule and HRD's compensation items,
 * issued, printed, optionally e-signed by the head of HRD, and filed in
 * the 201 File. Amounts are made up.
 */
class EmploymentCertificatesTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationalUnit $hrd;

    private Employee $chief;

    private ?User $hr = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-15 09:00:00');
        Storage::fake('local');

        $schedule = SalarySchedule::query()->create(['name' => 'Schedule 2027', 'effective_date' => '2027-01-01']);
        foreach ([6, 24] as $grade) {
            $schedule->rates()->create(['salary_grade' => $grade, 'step' => 1, 'monthly_salary' => $grade === 6 ? 20000 : 90000]);
        }

        // Only these rows, not the starting list the migration adds.
        CompensationItem::query()->delete();
        $this->item('PERA', 'monthly', amount: 2000, order: 10);
        $this->item('Mid-Year Bonus', 'salary_multiple', multiplier: 1, order: 20);
        $this->item('Clothing Allowance', 'annual', amount: 7000, order: 30);
        $this->item('Old Allowance', 'annual', amount: 999, order: 40, active: false);

        // The head of HRD signs.
        $this->hrd = OrganizationalUnit::factory()->create(['name' => 'Human Resource Division', 'code' => 'HRD']);
        $this->chief = $this->holder('Chief Personnel Specialist (Chief Human Resource Specialist)', 24, 'Juana', 'Reyes', 'female', '2015-01-01', $this->hrd->id);
    }

    public function test_only_hrd_with_the_permission_opens_the_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/hr/employment-certificates')->assertForbidden();
        $this->actingAs($this->userWith(['salary_notices.manage']))->get('/admin/hr/employment-certificates')->assertForbidden();

        $this->actingAs($this->hr())->get('/admin/hr/employment-certificates?tab=items')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/HR/EmploymentCertificates/Index')->has('items', 4));
    }

    public function test_the_draft_is_filled_in_from_the_plantilla_the_schedule_and_the_active_items(): void
    {
        $employee = $this->holder('Administrative Aide VI', 6, 'Kim', 'Banoyo', 'male', '2022-05-10');
        $employee->forceFill(['csc_entry_date' => '2021-03-01'])->save();

        $this->actingAs($this->hr())->get("/admin/hr/employment-certificates?tab=issue&employee={$employee->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('draft.honorific', 'Mr.')
                ->where('draft.service_since', '2021-03-01')
                ->where('draft.position_title', 'Administrative Aide VI')
                ->where('draft.employment_status', 'Permanent')
                ->where('draft.purpose', 'for whatever legal purpose this may serve him')
                ->where('draft.rows', [
                    ['label' => 'Basic Salary', 'monthly' => 20000, 'annual' => 240000],
                    ['label' => 'PERA', 'monthly' => 2000, 'annual' => 24000],
                    ['label' => 'Mid-Year Bonus', 'monthly' => null, 'annual' => 20000],
                    ['label' => 'Clothing Allowance', 'monthly' => null, 'annual' => 7000],
                ])
                ->where('signatories.0.value', $this->chief->user_id)
                ->where('signatories.0.position', 'Chief Personnel Specialist (Chief Human Resource Specialist)'));
    }

    public function test_someone_without_a_plantilla_item_gets_a_reason_instead_of_a_draft(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($this->hr())->get("/admin/hr/employment-certificates?tab=issue&employee={$employee->id}")
            ->assertInertia(fn (Assert $page) => $page->where('draft', null)->where('draftError', fn ($error) => str_contains($error, 'holds no plantilla item')));
    }

    public function test_issuing_keeps_a_snapshot_numbers_it_and_counts_monthly_rows_twelve_times(): void
    {
        $employee = $this->holder('Administrative Aide VI', 6, 'Kim', 'Banoyo', 'male', '2022-05-10');

        $this->actingAs($this->hr())->post('/admin/hr/employment-certificates', $this->issuePayload($employee, [
            'rows' => [
                ['label' => 'Basic Salary', 'monthly' => 20000, 'annual' => 1],
                ['label' => 'PERA', 'monthly' => 2000, 'annual' => null],
                ['label' => 'Clothing Allowance', 'monthly' => null, 'annual' => 6000],
            ],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $certificate = EmploymentCertificate::query()->sole();
        $this->assertSame('COE-2027-00001', $certificate->control_number);
        $this->assertSame([
            ['label' => 'Basic Salary', 'monthly' => 20000, 'annual' => 240000],
            ['label' => 'PERA', 'monthly' => 2000, 'annual' => 24000],
            ['label' => 'Clothing Allowance', 'monthly' => null, 'annual' => 6000],
        ], $certificate->compensation);
        $this->assertSame('270000.00', $certificate->annual_total);
        $this->assertSame('20000.00', $certificate->monthly_salary);
        $this->assertSame('JUANA REYES', $certificate->signatory_name);
        $this->assertTrue(AuditLog::query()->where('event', 'employment_certificate.issued')->exists());

        $this->actingAs($this->hr())->post('/admin/hr/employment-certificates', $this->issuePayload($employee))->assertSessionHasNoErrors();
        $this->assertTrue(EmploymentCertificate::query()->where('control_number', 'COE-2027-00002')->exists());
    }

    public function test_the_preview_shows_the_certificate_as_it_will_print_without_issuing_it(): void
    {
        $employee = $this->holder('Administrative Aide VI', 6, 'Kim', 'Banoyo', 'male', '2022-05-10');

        $this->actingAs($this->hr())->postJson('/admin/hr/employment-certificates/preview', $this->issuePayload($employee, [
            'rows' => [
                ['label' => 'Basic Salary', 'monthly' => 20000, 'annual' => null],
                ['label' => 'Clothing Allowance', 'monthly' => null, 'annual' => 6000],
            ],
        ]))->assertOk()
            ->assertJsonPath('certificate.addressee', 'MR. KIM BANOYO')
            ->assertJsonPath('certificate.since', 'May 10, 2022')
            ->assertJsonPath('certificate.issued', '15th day of January 2027')
            ->assertJsonPath('certificate.rows.0', ['label' => 'Basic Salary', 'monthly' => '20,000.00', 'annual' => '240,000.00'])
            ->assertJsonPath('certificate.total', '246,000.00')
            ->assertJsonPath('certificate.signatory_name', 'JUANA REYES');

        $this->assertSame(0, EmploymentCertificate::query()->count());

        $this->actingAs($this->hr())->postJson('/admin/hr/employment-certificates/preview', $this->issuePayload($employee, ['purpose' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('purpose');
    }

    public function test_the_head_of_hrds_own_certificate_is_signed_by_the_director_iv(): void
    {
        $director = $this->holder('Director IV', 24, 'Rita', 'Santos', 'female', '2010-01-01');
        $director->user->forceFill(['honorific' => 'Atty.'])->save();
        $chief = $this->chief->fresh('user');

        $this->actingAs($this->hr())->get("/admin/hr/employment-certificates?tab=issue&employee={$chief->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('signatories', 1)
                ->where('signatories.0.value', $director->user_id)
                ->where('signatories.0.position', 'Director IV')
                ->where('signatories.0.name', 'ATTY. RITA SANTOS')
                ->where('signatories.0.office', ''));

        // The chief can't sign their own.
        $this->actingAs($this->hr())->post('/admin/hr/employment-certificates', $this->issuePayload($chief, ['signatory_user_id' => $chief->user_id]))
            ->assertSessionHasErrors('signatory_user_id');

        $this->actingAs($this->hr())->post('/admin/hr/employment-certificates', $this->issuePayload($chief, [
            'signatory_user_id' => $director->user_id, 'signatory_position' => 'Director IV',
        ]))->assertSessionHasNoErrors();

        $certificate = EmploymentCertificate::query()->sole();
        $this->assertSame('ATTY. RITA SANTOS', $certificate->signatory_name);
        $this->assertSame('', $certificate->signatory_office);
    }

    public function test_with_no_director_iv_the_head_of_hrds_own_certificate_says_why_it_cant_be_signed(): void
    {
        $this->actingAs($this->hr())->get("/admin/hr/employment-certificates?tab=issue&employee={$this->chief->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('signatories', 0)
                ->where('noSignatoryReason', fn ($reason) => str_contains($reason, 'Director IV')));
    }

    public function test_hrd_may_issue_their_own_certificate(): void
    {
        $hr = $this->hr();
        $own = $this->holder('Human Resource Management Officer', 6, 'Own', 'Self', 'female', '2020-01-01');
        $own->forceFill(['user_id' => $hr->id])->save();

        $this->actingAs($hr)->post('/admin/hr/employment-certificates', $this->issuePayload($own->fresh()))->assertSessionHasNoErrors();

        $this->assertSame($own->id, EmploymentCertificate::query()->sole()->employee_id);
    }

    public function test_the_signatory_must_be_the_head_of_hrd(): void
    {
        $employee = $this->holder('Administrative Aide VI', 6, 'Kim', 'Banoyo', 'male', '2022-05-10');

        $this->actingAs($this->hr())->post('/admin/hr/employment-certificates', $this->issuePayload($employee, ['signatory_user_id' => $employee->user_id]))
            ->assertSessionHasErrors('signatory_user_id');
        $this->assertSame(0, EmploymentCertificate::query()->count());
    }

    public function test_printing_words_the_certificate_and_logs_someone_elses(): void
    {
        $employee = $this->holder('Administrative Aide VI', 6, 'Kim', 'Banoyo', 'male', '2022-05-10');
        $certificate = EmploymentCertificate::factory()->for($employee)->create([
            'issue_date' => '2024-12-10', 'honorific' => 'Mr.', 'addressee' => 'Kim B. Banoyo', 'surname' => 'Banoyo', 'sex' => 'male',
        ]);

        $this->actingAs($this->hr())->get("/admin/hr/employment-certificates/print?ids[]={$certificate->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('HR/EmploymentCertificatePrint')
                ->where('title', 'COE_Banoyo, Kim')
                ->where('certificates.0.addressee', 'MR. KIM B. BANOYO')
                ->where('certificates.0.called', 'Mr. Banoyo')
                ->where('certificates.0.possessive', 'his')
                ->where('certificates.0.issued', '10th day of December 2024')
                ->where('certificates.0.rows.1', ['label' => 'Clothing Allowance', 'monthly' => null, 'annual' => '7,000.00'])
                ->where('certificates.0.signature_url', null));

        $this->assertTrue(AuditLog::query()->where('event', 'employment_certificate.printed')->exists());
    }

    public function test_only_the_signatory_signs_with_their_e_signature_after_their_password(): void
    {
        $certificate = EmploymentCertificate::factory()->create(['signatory_user_id' => $this->chief->user_id]);
        Storage::disk('local')->put('signatures/chief.png', 'png');
        $chief = $this->chief->user;
        $chief->forceFill(['signature_path' => 'signatures/chief.png'])->save();
        $this->grant($chief, ['employment_certificates.manage']);

        $this->actingAs($this->hr())->post("/admin/hr/employment-certificates/{$certificate->id}/sign", ['password' => 'password'])->assertForbidden();
        $this->actingAs($chief)->post("/admin/hr/employment-certificates/{$certificate->id}/sign", ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertNull($certificate->fresh()->signed_at);

        $this->actingAs($chief)->post("/admin/hr/employment-certificates/{$certificate->id}/sign", ['password' => 'password'])->assertSessionHasNoErrors();

        $certificate->refresh();
        $this->assertNotNull($certificate->signed_at);
        $this->assertNotSame('signatures/chief.png', $certificate->signature_path);
        Storage::disk('local')->assertExists($certificate->signature_path);
        $this->actingAs($chief)->get("/admin/hr/employment-certificates/{$certificate->id}/signature")->assertOk();
    }

    public function test_the_signed_copy_is_filed_in_the_201_file_and_then_cannot_be_deleted(): void
    {
        $certificate = EmploymentCertificate::factory()->create();
        $other = EmploymentCertificate::factory()->create();

        $this->actingAs($this->hr())->post("/admin/hr/employment-certificates/{$certificate->id}/file", ['file' => UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $certificate->refresh();
        $this->assertTrue($certificate->isFiled());
        $this->assertSame(EmployeeDocumentType::CertificateOfEmployment, $certificate->document->document_type);

        $this->actingAs($this->hr())->delete("/admin/hr/employment-certificates/{$certificate->id}")->assertSessionHasErrors('certificate');
        $this->actingAs($this->hr())->delete("/admin/hr/employment-certificates/{$other->id}")->assertSessionHasNoErrors();
        $this->assertModelExists($certificate);
        $this->assertModelMissing($other);
    }

    public function test_hrd_maintains_and_reorders_the_compensation_items(): void
    {
        $hr = $this->hr();

        $this->actingAs($hr)->post('/admin/hr/compensation-items', ['name' => 'Year-End Bonus', 'basis' => 'salary_multiple', 'multiplier' => 1, 'amount' => 5, 'is_active' => true])
            ->assertSessionHasNoErrors();
        $bonus = CompensationItem::query()->where('name', 'Year-End Bonus')->sole();
        $this->assertNull($bonus->amount);
        $this->assertSame('1.00', $bonus->multiplier);

        $this->actingAs($hr)->post('/admin/hr/compensation-items', ['name' => 'Cash Gift', 'basis' => 'annual', 'is_active' => true])->assertSessionHasErrors('amount');

        $pera = CompensationItem::query()->where('name', 'PERA')->sole();
        $this->actingAs($hr)->put("/admin/hr/compensation-items/{$pera->id}", ['name' => 'PERA', 'basis' => 'monthly', 'amount' => 2500, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('2500.00', $pera->fresh()->amount);

        $this->actingAs($hr)->post("/admin/hr/compensation-items/{$pera->id}/move", ['direction' => 'down'])->assertSessionHasNoErrors();
        $this->assertSame(['Mid-Year Bonus', 'PERA', 'Clothing Allowance', 'Old Allowance', 'Year-End Bonus'], CompensationItem::query()->ordered()->pluck('name')->all());

        $this->actingAs($hr)->delete("/admin/hr/compensation-items/{$bonus->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($bonus);
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function issuePayload(Employee $employee, array $overrides = []): array
    {
        return [
            'employee_id' => $employee->id,
            'issue_date' => '2027-01-15',
            'service_since' => '2022-05-10',
            'honorific' => 'Mr.',
            'sex' => 'male',
            'purpose' => 'for whatever legal purpose this may serve him.',
            'signatory_user_id' => $this->chief->user_id,
            'signatory_position' => 'Chief Personnel Specialist (Chief Human Resource Specialist)',
            'rows' => [['label' => 'Basic Salary', 'monthly' => 20000, 'annual' => null]],
            ...$overrides,
        ];
    }

    private function item(string $name, string $basis, ?float $amount = null, ?float $multiplier = null, int $order = 0, bool $active = true): void
    {
        CompensationItem::query()->forceCreate(['name' => $name, 'basis' => $basis, 'amount' => $amount, 'multiplier' => $multiplier, 'sort_order' => $order, 'is_active' => $active]);
    }

    private function holder(string $title, int $grade, string $first, string $last, string $sex, string $from, ?int $unitId = null): Employee
    {
        $employee = Employee::factory()->create();
        $employee->user->forceFill(['first_name' => $first, 'last_name' => $last, 'middle_name' => null, 'honorific' => null, 'sex' => $sex])->save();

        $item = PlantillaItem::query()->create(['item_number' => strtoupper(substr($title, 0, 4)).'-'.$employee->id, 'position_title' => $title, 'salary_grade' => $grade, 'level' => 'second']);
        if ($unitId !== null) {
            $item->forceFill(['organizational_unit_id' => $unitId])->save();
        }

        $appointment = new PlantillaAppointment(['step' => 1, 'status' => 'permanent', 'nature' => 'original', 'date_from' => $from]);
        $appointment->forceFill(['plantilla_item_id' => $item->id, 'employee_id' => $employee->id])->save();

        return $employee->fresh('user');
    }

    private function hr(): User
    {
        return $this->hr ??= $this->userWith(['employment_certificates.manage', 'employee_documents.manage', 'employees.view']);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $this->grant($user, $permissions);

        return $user;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function grant(User $user, array $permissions): void
    {
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        }

        $user->roles()->attach($role);
    }
}
