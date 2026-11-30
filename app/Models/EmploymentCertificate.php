<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use Database\Factories\EmploymentCertificateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Certificate of Employment with the annual gross compensation, as
 * printed: every name, figure and row is a snapshot taken when it was
 * issued. Signed electronically when the signatory added their
 * e-signature (`signature_path`, a snapshot copy); filed once the signed
 * copy is in the 201 File. Written only by
 * App\Support\HR\EmploymentCertificates\EmploymentCertificates.
 */
class EmploymentCertificate extends Model
{
    /** @use HasFactory<EmploymentCertificateFactory> */
    use HasFactory;

    protected $hidden = ['signature_path'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date:Y-m-d',
            'service_since' => 'date:Y-m-d',
            'employment_status' => EmploymentStatus::class,
            'salary_grade' => 'integer',
            'step' => 'integer',
            'monthly_salary' => 'decimal:2',
            'compensation' => 'array',
            'annual_total' => 'decimal:2',
            'signed_at' => 'datetime',
            'filed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<PlantillaAppointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(PlantillaAppointment::class, 'plantilla_appointment_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function signatory(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signatory_user_id');
    }

    /** @return BelongsTo<EmployeeDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'employee_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function isFiled(): bool
    {
        return $this->filed_at !== null;
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeUnfiled(Builder $query): void
    {
        $query->whereNull('filed_at');
    }

    /** @return Attribute<string, never> */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => "Certificate of Employment {$this->control_number} of {$this->addressee}");
    }
}
