<?php

namespace App\Models\Pds;

use App\Enums\PdsSubmissionStatus;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A PDS as e-signed and submitted before December 2026, when IMIS dropped
 * signing and HR verification. Nothing writes these now; they are kept as
 * records, and so that older audit entries still resolve.
 */
class PdsSubmission extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => PdsSubmissionStatus::class,
            'snapshot' => 'encrypted:array',
            'pnpki_signatures' => 'array',
            'signed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * The PNPKI-signed PDF of this PDS, filed in the 201 File.
     *
     * @return BelongsTo<EmployeeDocument, $this>
     */
    public function pnpkiDocument(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'pnpki_document_id');
    }

    public function isPending(): bool
    {
        return $this->status === PdsSubmissionStatus::Submitted;
    }

    /**
     * How audit entries name it.
     *
     * @return Attribute<string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => 'PDS submission of '.$this->loadMissing('employee.user')->employee?->user?->name);
    }
}
