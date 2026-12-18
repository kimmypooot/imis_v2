<?php

namespace App\Http\Controllers\Api;

use App\Enums\AssignmentKind;
use App\Enums\AuditEvent;
use App\Enums\UnitType;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\ApplicationRole;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Support\HR\EmployeeAssignments;
use App\Support\HR\OfficeHeads;
use App\Support\SystemAccess\SystemAccessManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * URRS's Collecting Officers page, both ways. It reads the people who hold a
 * URRS role with the office each belongs to, and the offices themselves; and it
 * writes back what its administrators decide: a person's URRS role, and a move
 * to another office (a real HR reassignment, so it also needs the HR permission
 * IMIS asks of anyone recording one). Called server-to-server (AuthenticateUrrs);
 * `acting_user_id` names the IMIS user doing it and must hold the URRS
 * administrator role, so the audit trail names a person and not the token.
 */
class UrrsController extends Controller
{
    /** @var Collection<int, OrganizationalUnit>|null */
    private ?Collection $units = null;

    public function users(): JsonResponse
    {
        $users = $this->accesses()->get()
            ->filter(fn (ApplicationAccess $access) => $access->user?->status === UserStatus::Active && $access->role)
            ->map(fn (ApplicationAccess $access) => $this->row($access->user, $access))
            ->sortBy(fn (array $row) => mb_strtolower($row['name']))
            ->values();

        $offices = OrganizationalUnit::query()->where('unit_type', '!=', UnitType::Other)->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'unit_type', 'plantilla_only'])
            ->map(fn (OrganizationalUnit $unit) => ['id' => $unit->id, 'code' => $unit->code, 'name' => $unit->name, 'type' => $unit->unit_type->value, 'plantilla_only' => (bool) $unit->plantilla_only]);

        return response()->json(['data' => $users, 'offices' => $offices]);
    }

    /** Active staff matching a name or username, to give one of them a URRS role. */
    public function staff(Request $request): JsonResponse
    {
        // Everyone active in one office (its IMIS unit code), for URRS to list as that office's signatories.
        if (($officeCode = trim((string) $request->query('office_code'))) !== '') {
            // `is_head` marks who heads the office today (an officer-in-charge counts), as IMIS shows it.
            $unit = OrganizationalUnit::query()->where('code', $officeCode)->first();
            $head = $unit ? (app(OfficeHeads::class)->all()[$unit->id] ?? null) : null;
            $headId = $head['user']->id ?? null;
            $staff = User::query()->where('status', UserStatus::Active)->orderBy('name')->get()
                ->map(fn (User $user) => $this->row($user, null) + ['is_head' => $user->id === $headId])
                ->where('office_code', $officeCode)->values();

            // An officer-in-charge or caretaker belongs to another office (a Director II of Samar heading Eastern Samar), so add them.
            if ($head && ! $staff->contains('id', $headId)) {
                $staff->push($this->row($head['user'], null) + ['is_head' => true]);
            }

            return response()->json(['data' => $staff]);
        }

        $term = trim((string) $request->query('search'));
        abort_if(mb_strlen($term) < 2, 422, 'Type at least two letters.');

        $held = $this->accesses()->get()->keyBy('user_id');
        $staff = User::query()->where('status', UserStatus::Active)
            ->where(fn (Builder $query) => $query->where('name', 'like', "%{$term}%")->orWhere('username', 'like', "%{$term}%"))
            ->orderBy('name')->limit(20)->get()
            ->map(fn (User $user) => $this->row($user, $held->get($user->id)));

        return response()->json(['data' => $staff->values()]);
    }

    /** Gives, changes or (with a null `role_code`) takes away the person's URRS role. */
    public function setRole(Request $request, User $user, SystemAccessManager $access): JsonResponse
    {
        $data = $request->validate([
            'acting_user_id' => ['required', 'integer'],
            'role_code' => ['nullable', 'string'],
        ]);
        $actor = $this->actor((int) $data['acting_user_id']);
        $application = $this->application();

        abort_if($actor->is($user), 422, 'You cannot change your own URRS access.');
        abort_unless($user->isActive(), 422, 'That account is not active.');

        $role = null;
        if (($data['role_code'] ?? null) !== null) {
            $role = ApplicationRole::query()->where('application_id', $application->id)->where('code', $data['role_code'])->first();
            abort_unless($role, 422, 'URRS has no such role.');
        }

        Auth::setUser($actor);
        $access->set($application, $user, $role);

        return response()->json(['data' => $this->row($user->refresh(), $this->accesses()->where('user_id', $user->id)->first())]);
    }

    /**
     * Records the person's reassignment to another office, as HR would. Only for
     * someone who already holds a URRS role, and only for a user allowed to record
     * reassignments in IMIS (never their own).
     */
    public function reassign(Request $request, User $user, EmployeeAssignments $assignments): JsonResponse
    {
        $actor = $this->actor((int) $request->validate(['acting_user_id' => ['required', 'integer']])['acting_user_id']);
        $employee = $user->employee;

        abort_unless($employee && $this->accesses()->where('user_id', $user->id)->exists(), 422, 'That person has no URRS role or no employee record.');
        abort_unless(Gate::forUser($actor)->allows('reassign', $employee), 403, 'You may not record reassignments in IMIS. Ask HR to do it.');

        $data = $request->validate(
            collect($assignments->rules($employee))->only(['to_unit_id', 'effective_date', 'order_number', 'order_date', 'remarks'])->all(),
            [],
            EmployeeAssignments::attributes(),
        ) + ['kind' => AssignmentKind::Reassignment->value];

        Auth::setUser($actor);
        $result = $assignments->record($employee->load('user'), $data, $actor);
        $assignment = $result['assignment'];

        $this->audit()->record(
            AuditEvent::EmployeeAssignmentRecorded,
            "Recorded the {$assignment->label} to {$assignment->toUnit?->name} (from URRS)",
            $assignment,
            array_filter(['kind' => $assignment->kind->value, 'effective_date' => $assignment->effective_date->toDateString(), 'office_moved' => $result['office']]),
        );

        return response()->json(['data' => $this->row($user->refresh(), $this->accesses()->where('user_id', $user->id)->first()), 'moved' => (bool) $result['office']]);
    }

    private function application(): Application
    {
        return Application::query()->where('short_name', config('urrs.application'))->firstOrFail();
    }

    /** The IMIS user making the change; must be a URRS administrator. */
    private function actor(int $id): User
    {
        $actor = User::query()->find($id);
        $role = $actor?->isActive() ? $this->application()->accessFor($actor)?->role : null;

        abort_unless($role?->code === config('urrs.admin_role'), 403, 'Only a URRS administrator may do this.');

        return $actor;
    }

    /**
     * @return Builder<ApplicationAccess>
     */
    private function accesses(): Builder
    {
        return ApplicationAccess::query()
            ->where('application_id', Application::query()->where('short_name', config('urrs.application'))->value('id') ?? 0)
            ->with(['role:id,name,code', 'user']);
    }

    /** @return array<string, mixed> */
    private function row(User $user, ?ApplicationAccess $access): array
    {
        $this->units ??= OrganizationalUnit::query()->get(['id', 'parent_id', 'code', 'name', 'unit_type'])->keyBy('id');
        $office = OrganizationalUnit::officeIn($this->units, $user->organizational_unit_id);

        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'position' => (string) $user->position,
            'email' => (string) $user->email,
            'role' => $access?->role?->name,
            'role_code' => $access?->role?->code,
            'office_name' => $office?->name,
            'office_code' => $office?->code,
        ];
    }
}
