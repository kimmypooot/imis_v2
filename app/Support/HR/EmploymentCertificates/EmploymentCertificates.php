<?php

namespace App\Support\HR\EmploymentCertificates;

use App\Enums\EmployeeDocumentType;
use App\Enums\Sex;
use App\Models\Employee;
use App\Models\EmploymentCertificate;
use App\Models\PlantillaAppointment;
use App\Models\PlantillaItem;
use App\Models\User;
use App\Support\HR\EmployeeDocuments;
use App\Support\HR\Payroll\PayslipApprovers;
use App\Support\HR\Plantilla\SalarySchedules;
use App\Support\HR\Signatures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of Certificates of Employment: "This is to certify that
 * … is an employee of this Regional Office since …", with the annual gross
 * compensation table, on the CSC RO VIII letterhead.
 *
 * HRD issues them (their own included). IMIS fills in the details from the
 * plantilla, the salary schedule and the compensation items; HRD can drop
 * or change a row for that one person before issuing. The head of HRD
 * signs: by hand or with a PNPKI digital signature outside IMIS, or in
 * IMIS with their saved e-signature. The lower left is left free for the
 * notary. The signed copy is filed in the 201 File.
 */
class EmploymentCertificates
{
    public const PLACE = 'the Government Center, Candahug, Palo, Leyte, Philippines';

    public const OFFICE = 'Human Resource Division';

    /** The head of HRD's own certificate is signed by the Director IV (printed with no office line). */
    public const DIRECTOR_POSITION = 'Director IV';

    public const MAX_ROWS = 40;

    public function __construct(
        private readonly SalarySchedules $schedules,
        private readonly CompensationItems $items,
        private readonly PayslipApprovers $hrdHeads,
        private readonly EmployeeDocuments $documents,
        private readonly Signatures $signatures,
    ) {}

    // ── Issuing ──────────────────────────────────────────────────────

    /**
     * Who can get a certificate: everyone holding a plantilla item now.
     *
     * @return Collection<int, array{value: int, label: string, description: string}>
     */
    public function employeeOptions(): Collection
    {
        return PlantillaAppointment::query()->whereNull('date_to')
            ->with(['item', 'employee.user'])->get()
            ->filter(fn (PlantillaAppointment $period) => $period->employee?->user?->isActive())
            ->unique('employee_id')
            ->sortBy(fn (PlantillaAppointment $period) => Str::lower($period->employee->user->last_name ?? $period->employee->user->name))
            ->map(fn (PlantillaAppointment $period) => [
                'value' => $period->employee_id,
                'label' => $period->employee->user->name,
                'description' => $period->item->position_title,
            ])->values();
    }

    /**
     * The certificate as IMIS would issue it today, for HRD to check.
     *
     * @return array<string, mixed>
     */
    public function draft(Employee $employee): array
    {
        $period = $this->currentPeriod($employee);
        $salary = (float) $this->salaryOf($period);
        $user = $employee->user;
        $sex = Sex::tryFrom((string) ($user->sex instanceof Sex ? $user->sex->value : $user->sex))?->value;

        return [
            'employee_id' => $employee->id,
            'name' => $user->name,
            'photo_url' => $user->profile_photo_url,
            'addressee' => $this->plainName($user),
            'honorific' => $user->honorific ?: $this->defaultHonorific($sex),
            'surname' => $user->last_name ?: Str::afterLast(trim($user->name), ' '),
            'sex' => $sex,
            'service_since' => $this->serviceSince($employee)?->toDateString(),
            'position_title' => $period->item->position_title,
            'employment_status' => $period->status->label(),
            'salary_grade' => $period->item->salary_grade,
            'step' => $period->step,
            'monthly_salary' => $salary,
            'rows' => $this->items->rowsFor($salary),
            'purpose' => $this->defaultPurpose($sex),
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'issue_date' => ['required', 'date', 'after:2000-01-01'],
            'service_since' => ['required', 'date', 'before_or_equal:issue_date'],
            'honorific' => ['nullable', 'string', 'max:20'],
            'sex' => ['nullable', 'in:male,female'],
            'purpose' => ['required', 'string', 'max:255'],
            'signatory_user_id' => ['required', 'integer'],
            'signatory_position' => ['required', 'string', 'max:255'],
            'rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*.label' => ['required', 'string', 'max:150'],
            'rows.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rows.*.annual' => ['nullable', 'required_without:rows.*.monthly', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    /**
     * Issues a certificate. The position, status, grade, step and salary
     * are always today's from the plantilla; the rest is as HRD checked it.
     *
     * @param  array<string, mixed>  $data  validated by rules()
     */
    public function issue(Employee $employee, array $data, User $preparer): EmploymentCertificate
    {
        $certificate = $this->make($employee, $data, $preparer);

        return DB::transaction(function () use ($certificate) {
            $certificate->forceFill(['control_number' => $this->nextControlNumber($certificate->issue_date->year)])->save();

            return $certificate;
        });
    }

    /**
     * The certificate as it would be issued, not saved: what "Preview"
     * shows, worded by printable() exactly as the printout will be.
     *
     * @param  array<string, mixed>  $data  validated by rules()
     */
    public function make(Employee $employee, array $data, User $preparer): EmploymentCertificate
    {
        $period = $this->currentPeriod($employee);
        $salary = $this->salaryOf($period);
        $options = $this->signatoryOptions($employee);
        $signatory = $options->firstWhere('value', (int) $data['signatory_user_id'])
            ?? throw ValidationException::withMessages(['signatory_user_id' => $options->isEmpty()
                ? $this->noSignatoryReason($employee)
                : 'Choose '.$options->pluck('label')->implode(' or ').' as the signatory.']);

        // A monthly row is always twelve months a year.
        $rows = collect($data['rows'])->map(function (array $row) {
            $monthly = isset($row['monthly']) && $row['monthly'] !== '' ? round((float) $row['monthly'], 2) : null;

            return [
                'label' => trim($row['label']),
                'monthly' => $monthly,
                'annual' => $monthly !== null ? round($monthly * 12, 2) : round((float) $row['annual'], 2),
            ];
        })->values();

        $user = $employee->user;
        $certificate = new EmploymentCertificate;
        $certificate->forceFill([
            'employee_id' => $employee->id,
            'plantilla_appointment_id' => $period->id,
            'issue_date' => $data['issue_date'],
            'addressee' => $this->plainName($user),
            'honorific' => filled($data['honorific'] ?? null) ? trim($data['honorific']) : null,
            'surname' => $user->last_name ?: Str::afterLast(trim($user->name), ' '),
            'sex' => $data['sex'] ?? null,
            'service_since' => $data['service_since'],
            'position_title' => $period->item->position_title,
            'employment_status' => $period->status,
            'salary_grade' => $period->item->salary_grade,
            'step' => $period->step,
            'monthly_salary' => $salary,
            'compensation' => $rows->all(),
            'annual_total' => round($rows->sum('annual'), 2),
            'purpose' => rtrim(trim($data['purpose']), '.'),
            'signatory_user_id' => $signatory['value'],
            'signatory_name' => $signatory['name'],
            'signatory_position' => trim($data['signatory_position']),
            'signatory_office' => $signatory['office'],
            'prepared_by' => $preparer->id,
        ]);

        return $certificate->setRelation('employee', $employee);
    }

    /**
     * Who may sign $employee's certificate: the head of HRD (the Chief HRS)
     * and anyone designated head of HRD. When the certificate is the head
     * of HRD's own, whoever holds the Director IV item signs instead.
     * Nobody is ever offered for their own.
     *
     * @return Collection<int, array{value: int, name: string, position: string, office: string, label: string}>
     */
    public function signatoryOptions(?Employee $employee = null): Collection
    {
        $heads = $this->hrdHeads->approvers();

        if ($employee !== null && $heads->contains('id', $employee->user_id)) {
            $director = $this->directorIv();

            return collect($director && $director->id !== $employee->user_id ? [$this->option($director, self::DIRECTOR_POSITION, '')] : []);
        }

        $chief = $this->hrdHeads->chief();

        return $heads
            ->reject(fn (User $user) => $user->id === $employee?->user_id)
            ->map(fn (User $user) => $this->option($user, $chief?->is($user) ? PayslipApprovers::HEAD_TITLE : 'Officer-in-Charge', self::OFFICE))
            ->values();
    }

    /** Why nobody can sign $employee's certificate, for the issue form. */
    public function noSignatoryReason(Employee $employee): string
    {
        return $this->hrdHeads->approvers()->contains('id', $employee->user_id)
            ? 'This is the head of HRD\'s own certificate, so the Director IV signs it, but nobody holds the Director IV item on the Plantilla now.'
            : 'Nobody holds the Chief Human Resource Specialist item at HRD on the Plantilla, and nobody is designated head of HRD.';
    }

    // ── Signing, deleting, filing ────────────────────────────────────

    /**
     * The signatory signs in IMIS with their saved e-signature (a snapshot
     * copy, so changing it later never alters the certificate). Optional:
     * a certificate can also be signed by hand or with PNPKI.
     */
    public function sign(EmploymentCertificate $certificate, User $signer): EmploymentCertificate
    {
        if ($certificate->isFiled()) {
            throw ValidationException::withMessages(['certificate' => 'This certificate is already in the 201 File.']);
        }
        if ($certificate->isSigned()) {
            throw ValidationException::withMessages(['certificate' => 'This certificate is already signed.']);
        }
        if ($certificate->signatory_user_id !== $signer->id) {
            throw ValidationException::withMessages(['certificate' => 'Only the signatory can sign this certificate.']);
        }
        if (! Signatures::exists($signer->signature_path)) {
            throw ValidationException::withMessages(['certificate' => 'Save your e-signature first (your profile → E-signature).']);
        }

        $certificate->forceFill(['signature_path' => $this->signatures->snapshot($signer->signature_path), 'signed_at' => now()])->save();

        return $certificate;
    }

    /** An unfiled certificate can be deleted (and issued again). */
    public function delete(EmploymentCertificate $certificate): void
    {
        if ($certificate->isFiled()) {
            throw ValidationException::withMessages(['certificate' => 'This certificate is already in the 201 File and can\'t be deleted. Archive the document there if it was wrong.']);
        }

        $path = $certificate->signature_path;
        $certificate->delete();
        $this->signatures->deleteSnapshot($path);
    }

    /** Files the signed copy in the employee's 201 File. */
    public function file(EmploymentCertificate $certificate, UploadedFile $file, User $uploader): EmploymentCertificate
    {
        if ($certificate->isFiled()) {
            throw ValidationException::withMessages(['file' => 'This certificate is already in the 201 File.']);
        }

        return DB::transaction(function () use ($certificate, $file, $uploader) {
            $document = $this->documents->store($certificate->employee, $file, [
                'document_type' => EmployeeDocumentType::CertificateOfEmployment->value,
                'title' => 'Certificate of Employment issued '.$certificate->issue_date->format('F j, Y'),
                'document_date' => $certificate->issue_date->toDateString(),
            ], $uploader);

            $certificate->forceFill(['employee_document_id' => $document->id, 'filed_at' => now()])->save();

            return $certificate;
        });
    }

    // ── Presenting ───────────────────────────────────────────────────

    /** HRD's file name: "COE_Banoyo, Kim Benedick". */
    public function fileName(EmploymentCertificate $certificate): string
    {
        $user = $certificate->employee->user;
        $name = $user->last_name && $user->first_name ? "{$user->last_name}, {$user->first_name}" : $user->name;

        return 'COE_'.$name;
    }

    /**
     * A row of the register.
     *
     * @return array<string, mixed>
     */
    public function present(EmploymentCertificate $certificate, User $viewer): array
    {
        return [
            'id' => $certificate->id,
            'control_number' => $certificate->control_number,
            'employee_id' => $certificate->employee_id,
            'name' => $certificate->employee->user->name,
            'photo_url' => $certificate->employee->user->profile_photo_url,
            'position' => $certificate->position_title,
            'issue_date' => $certificate->issue_date->toDateString(),
            'annual_total' => (float) $certificate->annual_total,
            'signatory_name' => $certificate->signatory_name,
            'signed' => $certificate->isSigned(),
            'filed' => $certificate->isFiled(),
            'document_id' => $certificate->employee_document_id,
            'file_name' => $this->fileName($certificate),
            'can_sign' => ! $certificate->isSigned() && ! $certificate->isFiled() && $certificate->signatory_user_id === $viewer->id,
        ];
    }

    /**
     * Everything the print page writes, already worded.
     *
     * @return array<string, mixed>
     */
    public function printable(EmploymentCertificate $certificate): array
    {
        $money = fn (?float $amount) => $amount === null ? null : number_format($amount, 2);
        $male = $certificate->sex === Sex::Male->value;
        $female = $certificate->sex === Sex::Female->value;
        $called = trim(($certificate->honorific ? $certificate->honorific.' ' : '').$certificate->surname);
        $issued = $certificate->issue_date;

        return [
            'id' => $certificate->id,
            'control_number' => $certificate->control_number,
            'file_name' => $this->fileName($certificate),
            'addressee' => Str::upper(trim(($certificate->honorific ? $certificate->honorific.' ' : '').$certificate->addressee)),
            'since' => $certificate->service_since->format('F j, Y'),
            'position' => $certificate->position_title,
            'status' => Str::lower($certificate->employment_status->label()),
            'salary_grade' => $certificate->salary_grade,
            'step' => $certificate->step,
            'possessive' => $male ? 'his' : ($female ? 'her' : 'his/her'),
            'called' => $called,
            'purpose' => $certificate->purpose,
            'rows' => collect($certificate->compensation)->map(fn (array $row) => [
                'label' => $row['label'],
                'monthly' => $money($row['monthly'] ?? null),
                'annual' => $money((float) $row['annual']),
            ])->all(),
            'total' => $money((float) $certificate->annual_total),
            'issued' => $this->ordinal($issued->day).' day of '.$issued->format('F Y'),
            'place' => self::PLACE,
            'signatory_name' => Str::upper($certificate->signatory_name),
            'signatory_position' => $certificate->signatory_position,
            'signatory_office' => $certificate->signatory_office,
            'signature_url' => $certificate->isSigned() ? route('admin.hr.employment-certificates.signature', $certificate) : null,
        ];
    }

    // ── Internals ────────────────────────────────────────────────────

    /**
     * A signatory as printed: the name with its honorific ("ATTY. MARILYN
     * E. TALDO"), the position, and the office line (empty for the
     * Director IV).
     *
     * @return array{value: int, name: string, position: string, office: string, label: string}
     */
    private function option(User $user, string $position, string $office): array
    {
        $name = $user->first_name
            ? User::composeName($user->first_name, $user->middle_name, $user->last_name, $user->name_extension, $user->honorific)
            : $user->name;

        return [
            'value' => $user->id,
            'name' => Str::upper($name),
            'position' => $position,
            'office' => $office,
            'label' => "{$user->name} ({$position})",
        ];
    }

    /** Whoever holds the one Director IV item now, if exactly one and active. */
    private function directorIv(): ?User
    {
        $items = PlantillaItem::query()->active()
            ->whereRaw('LOWER(TRIM(position_title)) = ?', [mb_strtolower(self::DIRECTOR_POSITION)])
            ->whereHas('incumbency')
            ->with('incumbency.employee.user')
            ->get();

        $user = $items->count() === 1 ? $items->first()->incumbency->employee?->user : null;

        return $user?->isActive() ? $user : null;
    }

    /** Their open plantilla period, complete enough to certify. */
    private function currentPeriod(Employee $employee): PlantillaAppointment
    {
        $period = PlantillaAppointment::query()->where('employee_id', $employee->id)->whereNull('date_to')
            ->with('item')->orderByDesc('date_from')->first();

        if ($period === null) {
            throw ValidationException::withMessages(['employee_id' => 'This employee holds no plantilla item now, so there is no position or salary to certify.']);
        }
        if (! $period->isComplete()) {
            throw ValidationException::withMessages(['employee_id' => 'Complete their period on the Plantilla first ('.implode(', ', $period->missingDetails()).').']);
        }

        return $period;
    }

    /** What the period pays today: the salary schedule in force today. */
    private function salaryOf(PlantillaAppointment $period): float
    {
        return $this->schedules->salaryOf($period, today())
            ?? throw ValidationException::withMessages(['employee_id' => "The salary schedule in force has no amount for SG {$period->item->salary_grade}, Step {$period->step}. Enter it under Salary Schedules first."]);
    }

    /**
     * When they joined this office: the CSC entry date, else the original
     * appointment date, else their first period on the plantilla.
     */
    private function serviceSince(Employee $employee): ?Carbon
    {
        $first = PlantillaAppointment::query()->where('employee_id', $employee->id)->whereNotNull('date_from')->min('date_from');

        return $employee->csc_entry_date ?? $employee->original_appointment_date ?? ($first ? Carbon::parse($first) : null);
    }

    private function nextControlNumber(int $year): string
    {
        $prefix = "COE-{$year}-";
        $last = EmploymentCertificate::query()->where('control_number', 'like', $prefix.'%')->lockForUpdate()->max('control_number');
        $next = $last ? ((int) Str::after($last, $prefix)) + 1 : 1;

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    private function defaultHonorific(?string $sex): ?string
    {
        return match ($sex) {
            Sex::Male->value => 'Mr.',
            Sex::Female->value => 'Ms.',
            default => null,
        };
    }

    private function defaultPurpose(?string $sex): string
    {
        $object = match ($sex) {
            Sex::Male->value => 'him',
            Sex::Female->value => 'her',
            default => 'him/her',
        };

        return "for whatever legal purpose this may serve {$object}";
    }

    /** The name without an honorific: "Kim Benedick M. Banoyo". */
    private function plainName(User $user): string
    {
        return $user->first_name
            ? User::composeName($user->first_name, $user->middle_name, $user->last_name, $user->name_extension)
            : $user->name;
    }

    private function ordinal(int $day): string
    {
        $suffix = in_array($day % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$day % 10] ?? 'th');

        return $day.$suffix;
    }
}
