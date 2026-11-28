<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\EmploymentCertificate;
use App\Models\User;

/**
 * Certificates of Employment. HRD with `employment_certificates.manage`
 * issues, prints, deletes and files them, their own included. Filing also
 * needs the right to add to the employee's 201 File. Only the signatory
 * signs one with their e-signature. Super Administrators pass through
 * Gate::before.
 */
class EmploymentCertificatePolicy
{
    public function manage(User $user): bool
    {
        return $user->hasPermission(PermissionName::EmploymentCertificatesManage->value);
    }

    /** Printing a certificate. */
    public function view(User $user, EmploymentCertificate $certificate): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, EmploymentCertificate $certificate): bool
    {
        return $this->manage($user);
    }

    public function file(User $user, EmploymentCertificate $certificate): bool
    {
        return $this->manage($user) && $user->can('manageDocuments', $certificate->employee);
    }

    /**
     * Only the signatory signs. Gate::before lets a Super Administrator
     * through here, so EmploymentCertificates::sign() checks it again.
     */
    public function sign(User $user, EmploymentCertificate $certificate): bool
    {
        return $this->manage($user) && $certificate->signatory_user_id === $user->id;
    }
}
