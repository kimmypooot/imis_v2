<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\PermissionName;
use App\Enums\UserStatus;
use App\Models\Pds\PdsLearningDevelopment;
use App\Models\Pds\PdsProfile;
use App\Models\Pds\PdsSubmission;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * HR-1: a person's employee record, one per user. Identity (name, sex,
 * birthday, position, office) is read from the user; this holds the
 * employment facts HR owns. Personal data under RA 10173: every read by
 * someone other than the employee is audited (see EmployeeController).
 *
 * @property-read int|null $items_count with withCount('payItems as items_count') (PayProfileController)
 */
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /**
     * `user_id` is deliberately not fillable: it is set once, explicitly,
     * when the record is created, and never moved to another person.
     */
    protected $fillable = [
        'employee_number',
        'biometric_id',
        'is_pwd',
        'family_visit_eligible',
        'pwd_id_number',
        'employment_status',
        'original_appointment_date',
        'csc_entry_date',
        'separation_date',
        'separation_reason',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'employment_status' => EmploymentStatus::class,
            'original_appointment_date' => 'date:Y-m-d',
            'csc_entry_date' => 'date:Y-m-d',
            'separation_date' => 'date:Y-m-d',
            'is_pwd' => 'boolean',
            'pwd_id_number' => 'encrypted',
            // HR-6 leave settings (written by LeaveCredits::updateSettings).
            'is_solo_parent' => 'boolean',
            'family_visit_eligible' => 'boolean',
            'solo_parent_id_number' => 'encrypted',
            'solo_parent_id_expiry' => 'date:Y-m-d',
        ];
    }

    /**
     * HR-6: who recommends this person's leave (CS Form 6, Part B).
     *
     * @return BelongsTo<User, $this>
     */
    public function immediateSupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'immediate_supervisor_id');
    }

    /**
     * The offices they head today by designation, in a concurrent capacity
     * (besides their own office).
     *
     * @return HasMany<EmployeeAssignment, $this>
     */
    public function headDesignations(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class)->headingOn()->orderBy('effective_date');
    }

    /**
     * The offices they head today by designation, and as what ("OIC",
     * "Caretaker"). Needs headDesignations.toUnit, eager-loaded where many
     * are listed.
     *
     * @return array<int, array{office: string, capacity: string}>
     */
    public function concurrentOffices(): array
    {
        return $this->headDesignations
            ->filter(fn (EmployeeAssignment $designation) => $designation->toUnit !== null)
            ->map(fn (EmployeeAssignment $designation) => [
                'office' => $designation->toUnit->short_name ?: $designation->toUnit->name,
                'capacity' => $designation->capacity()->shortLabel(),
                'concurrent' => $designation->capacity()->isConcurrent(),
            ])
            ->unique('office')->values()->all();
    }

    /**
     * HR-6: the leave-credit ledger (the leave card's lines).
     *
     * @return HasMany<LeaveLedgerEntry, $this>
     */
    public function leaveLedger(): HasMany
    {
        return $this->hasMany(LeaveLedgerEntry::class);
    }

    /**
     * HR-6: imported months of the paper/Excel leave card (history only).
     *
     * @return HasMany<LeaveCardMonth, $this>
     */
    public function leaveCardMonths(): HasMany
    {
        return $this->hasMany(LeaveCardMonth::class);
    }

    /**
     * The same ledger, named for the `{entry}` route parameter so admin
     * routes can scope an entry to its employee.
     *
     * @return HasMany<LeaveLedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->leaveLedger();
    }

    /**
     * The imported card months, named for the `{cardMonth}` route
     * parameter so admin routes can scope a month to its employee.
     *
     * @return HasMany<LeaveCardMonth, $this>
     */
    public function cardMonths(): HasMany
    {
        return $this->leaveCardMonths();
    }

    /**
     * The compensatory time off certificates, named for the `{certificate}`
     * route parameter so admin routes can scope one to its employee.
     *
     * @return HasMany<CtoCertificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(CtoCertificate::class);
    }

    /** A solo parent with an ID that hasn't expired (Solo Parent Leave). */
    public function hasValidSoloParentId(?Carbon $on = null): bool
    {
        return $this->is_solo_parent
            && filled($this->solo_parent_id_number)
            && ($this->solo_parent_id_expiry === null || $this->solo_parent_id_expiry->gte(($on ?? today())->copy()->startOfDay()));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * HR-2: the single-value items of this person's PDS. The repeating
     * sections are their own models (App\Models\Pds), defined by PdsSchema.
     *
     * @return HasOne<PdsProfile, $this>
     */
    public function pdsProfile(): HasOne
    {
        return $this->hasOne(PdsProfile::class);
    }

    /**
     * HR-2b: the signed PDS submissions (the verified ones are the PDS
     * history in the 201 file).
     *
     * @return HasMany<PdsSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(PdsSubmission::class);
    }

    /**
     * HR-2c: the documents in this person's 201 file (incl. archived).
     */
    /**
     * SALN filings (entry, annual, exit).
     *
     * @return HasMany<Saln, $this>
     */
    public function salns(): HasMany
    {
        return $this->hasMany(Saln::class);
    }

    /** @return HasMany<SalnExemption, $this> */
    public function salnExemptions(): HasMany
    {
        return $this->hasMany(SalnExemption::class);
    }

    /** @return HasMany<EmployeeDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * HR-3: the Learning & Development log (PDS Section VI). Named for the
     * `{training}` route parameter, so admin routes can scope it.
     *
     * @return HasMany<PdsLearningDevelopment, $this>
     */
    public function trainings(): HasMany
    {
        return $this->hasMany(PdsLearningDevelopment::class);
    }

    /**
     * HR-4: periods of service on plantilla items (incl. past ones).
     *
     * @return HasMany<PlantillaAppointment, $this>
     */
    public function plantillaAppointments(): HasMany
    {
        return $this->hasMany(PlantillaAppointment::class);
    }

    /**
     * HR-5: Service Record lines entered by hand (other agencies).
     *
     * @return HasMany<ServiceRecordEntry, $this>
     */
    public function serviceRecordEntries(): HasMany
    {
        return $this->hasMany(ServiceRecordEntry::class);
    }

    /**
     * Casual / contractual / Job Order / Contract of Service periods (the Non-Plantilla page).
     *
     * @return HasMany<NonPlantillaContract, $this>
     */
    public function nonPlantillaContracts(): HasMany
    {
        return $this->hasMany(NonPlantillaContract::class);
    }

    /**
     * HR-1b: movements between offices (reassignments, details, …).
     *
     * @return HasMany<EmployeeAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class);
    }

    /**
     * DTR: the work schedules assigned to them over time.
     *
     * @return HasMany<EmployeeWorkSchedule, $this>
     */
    public function workSchedules(): HasMany
    {
        return $this->hasMany(EmployeeWorkSchedule::class);
    }

    /**
     * HR-8: recurring allowances and deductions on their pay profile.
     *
     * @return HasMany<EmployeePayItem, $this>
     */
    public function payItems(): HasMany
    {
        return $this->hasMany(EmployeePayItem::class);
    }

    /**
     * HR-8: loans repaid through payroll.
     *
     * @return HasMany<EmployeeLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(EmployeeLoan::class);
    }

    /**
     * How audit entries name this record ("Employee record of Juan D.
     * Cruz"), since it has no name of its own.
     *
     * @return Attribute<string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => 'Employee record of '.$this->loadMissing('user')->user?->name);
    }

    public function isSeparated(): bool
    {
        return $this->separation_date !== null && $this->separation_date->isPast();
    }

    /**
     * Staff whose account is active. Pickers of people (appointing,
     * recording periods, assigning schedules, bulk entries) list only
     * these: an inactive account is hidden everywhere it can be chosen.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithActiveAccount(Builder $query): void
    {
        $query->whereHas('user', fn (Builder $query) => $query->where('status', UserStatus::Active));
    }

    /**
     * Validation for an employee picked from such a list: the record
     * exists and its account is active.
     */
    public static function activeAccountRule(): Exists
    {
        return Rule::exists('employees', 'id')->where(fn ($query) => $query->whereIn('user_id', User::query()->where('status', UserStatus::Active)->select('id')));
    }

    /**
     * People whose Daily Time Record IMIS keeps: everyone but Contract of
     * Service personnel, who aren't government employees and file no DTR.
     * A record whose employment status isn't set yet still counts.
     *
     * @param  Builder<self>  $query
     */
    public function scopeKeepsDtr(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('employment_status')->orWhere('employment_status', '!=', EmploymentStatus::ContractOfService->value));
    }

    /**
     * The records a viewer may see: everyone's with `employees.view`, their
     * offices' with `employees.view_unit` (officesSupervisedBy), and always
     * their own. The policy applies the same rule to a single record.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->hasPermission(PermissionName::EmployeesView->value)) {
            return;
        }

        $query->where(function (Builder $query) use ($viewer) {
            $query->where('user_id', $viewer->id);

            $offices = self::officesSupervisedBy($viewer);
            if ($offices !== []) {
                $query->orWhereHas('user', fn (Builder $user) => $user->whereIn('organizational_unit_id', $offices));
            }
        });
    }

    /**
     * The offices whose staff a supervisor (`employees.view_unit`) sees:
     * their own and the offices under it (the head of a parent office such
     * as the Leyte field office), plus any they head today by designation
     * in a concurrent capacity (EmployeeAssignment::officesHeadedBy) — that
     * one closes by itself when the designation ends.
     *
     * @return array<int, int>
     */
    /**
     * Every office under a unit in the hierarchy, from one query.
     *
     * @return array<int, int>
     */
    private static function officesBelow(int $unitId): array
    {
        $byParent = OrganizationalUnit::query()->whereNotNull('parent_id')->get(['id', 'parent_id'])->groupBy('parent_id');
        $found = [];
        $queue = [$unitId];

        while ($queue !== []) {
            foreach ($byParent->get(array_shift($queue), []) as $child) {
                if (! in_array($child->id, $found, true)) {
                    $found[] = $child->id;
                    $queue[] = $child->id;
                }
            }
        }

        return $found;
    }

    public static function officesSupervisedBy(User $viewer): array
    {
        if (! $viewer->hasPermission(PermissionName::EmployeesViewUnit->value)) {
            return [];
        }

        $below = $viewer->organizational_unit_id ? self::officesBelow((int) $viewer->organizational_unit_id) : [];

        // Holding the item of an office that groups others (the Leyte field
        // office) means heading the offices under it.
        $grouped = PlantillaItem::query()
            ->whereHas('incumbency', fn (Builder $query) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('user_id', $viewer->id)))
            ->pluck('organizational_unit_id')->filter()->flatMap(fn ($unitId) => self::officesBelow((int) $unitId))->all();

        return collect([$viewer->organizational_unit_id, ...$below, ...$grouped, ...EmployeeAssignment::officesHeadedBy($viewer)])
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
