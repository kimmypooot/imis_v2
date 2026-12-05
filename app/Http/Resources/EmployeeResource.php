<?php

namespace App\Http\Resources;

use App\Enums\Sex;
use App\Models\Employee;
use App\Support\HR\LoyaltyAwards;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An employee record as the HR pages and "My Employee Record" show it:
 * identity read from the user account, employment facts from the record.
 * Expects `user.organizationalUnit` to be loaded.
 *
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->user;

        return [
            'id' => $this->id,
            'employee_number' => $this->employee_number,
            'biometric_id' => $this->biometric_id,
            'is_pwd' => (bool) $this->is_pwd,
            'family_visit_eligible' => (bool) $this->family_visit_eligible,
            // The ID number only for those who maintain the record and the person themselves.
            'pwd_id_number' => $this->is_pwd && ($this->user_id === $request->user()?->id || $request->user()?->can('update', $this->resource)) ? $this->pwd_id_number : null,
            'employment_status' => $this->employment_status?->value,
            'employment_status_label' => $this->employment_status?->label() ?? 'Not Set',
            'original_appointment_date' => $this->original_appointment_date?->toDateString(),
            'csc_entry_date' => $this->csc_entry_date?->toDateString(),
            // Years in the CSC and loyalty awards (LoyaltyAwards).
            'csc_service' => app(LoyaltyAwards::class)->summary($this->resource),
            'separation_date' => $this->separation_date?->toDateString(),
            'separation_reason' => $this->separation_reason,
            'remarks' => $this->remarks,
            'separated' => $this->isSeparated(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'list_name' => $user->list_name,
                'username' => $user->username,
                'email' => $user->email,
                'position' => $user->position,
                'sex' => $user->sex,
                'sex_label' => Sex::labelFor($user->sex),
                'birthday' => $user->birthday?->toDateString(),
                'status' => $user->status->value,
                'profile_photo_url' => $user->profile_photo_url,
                'unit' => $user->organizationalUnit?->short_name ?: $user->organizationalUnit?->name,
                'unit_id' => $user->organizational_unit_id,
                // Offices they also head by designation (concurrent capacity).
                'concurrent_units' => $this->resource->concurrentOffices(),
            ],
            // The parts of the name HR may correct (only for those who can).
            'personal' => $request->user()?->can('updatePersonal', $this->resource)
                ? $user->only(['honorific', 'first_name', 'middle_name', 'last_name', 'name_extension', 'sex'])
                    + ['birthday' => $user->birthday?->toDateString()]
                : null,
            // What this viewer may do — resolved here so the page never
            // guesses (the routes and policy still enforce it).
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
                'updatePersonal' => $request->user()?->can('updatePersonal', $this->resource) ?? false,
                'viewPds' => $request->user()?->can('viewPds', $this->resource) ?? false,
                'viewDocuments' => $request->user()?->can('viewDocuments', $this->resource) ?? false,
                'viewLd' => $request->user()?->can('viewLd', $this->resource) ?? false,
                'reassign' => $request->user()?->can('reassign', $this->resource) ?? false,
                'viewServiceRecord' => $request->user()?->can('viewServiceRecord', $this->resource) ?? false,
                'viewDtr' => $request->user()?->can('viewDtr', $this->resource) ?? false,
                'viewLeave' => $request->user()?->can('viewLeave', $this->resource) ?? false,
            ],
        ];
    }
}
