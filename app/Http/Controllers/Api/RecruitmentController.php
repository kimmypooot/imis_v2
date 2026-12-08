<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\OrganizationalUnit;
use App\Models\PlantillaItem;
use App\Models\PlantillaSelection;
use App\Models\User;
use App\Support\Committees\CurrentMembers;
use App\Support\HR\OfficeHeads;
use App\Support\HR\Plantilla\SalarySchedules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the Recruitment Portal reads from and reports to the plantilla.
 * Called server-to-server (AuthenticateRecruitmentPortal).
 */
class RecruitmentController extends Controller
{
    /**
     * The vacant plantilla items the portal can open a vacancy on: active,
     * nobody holds them, and no selection is already waiting on them.
     */
    public function vacantPositions(SalarySchedules $schedules): JsonResponse
    {
        $items = PlantillaItem::query()->active()
            ->whereDoesntHave('incumbency')
            ->whereDoesntHave('selections', fn ($query) => $query->pending())
            ->with('organizationalUnit')
            ->orderBy('position_title')
            ->get();

        return response()->json(['data' => $items->map(fn (PlantillaItem $item) => [
            'id' => $item->id,
            'item_number' => $item->item_number,
            'position_title' => $item->position_title,
            'salary_grade' => $item->salary_grade,
            'monthly_salary' => $item->salary_grade !== null ? $schedules->monthlySalary($item->salary_grade, 1) : null,
            'level' => $item->level?->value,
            'office_code' => $item->organizationalUnit?->code,
            'office_name' => $item->organizationalUnit?->name,
        ])->values()]);
    }

    /**
     * Who sits on the HRMPSB (the current members of that committee, with the
     * position written there) and who heads each office today.
     */
    public function board(OfficeHeads $officeHeads): JsonResponse
    {
        $positions = CurrentMembers::positionsOf((string) config('recruitment.committee'));
        $members = User::query()->whereIn('id', $positions->keys())->where('status', UserStatus::Active)->get();
        $heads = $officeHeads->all();
        $codes = OrganizationalUnit::query()->whereIn('id', array_keys($heads))->pluck('code', 'id');

        // What the portal needs to open an account for someone before their first sign-in.
        $application = Application::query()->where('short_name', config('recruitment.application'))->first();
        $roles = ApplicationAccess::query()->where('application_id', $application?->id)->with('role:id,code')->get()
            ->pluck('role.code', 'user_id');
        $account = fn (User $user): array => [
            'fname' => (string) ($user->legacyFirstName() ?? $user->name),
            'mname' => (string) $user->middle_name,
            'lname' => (string) $user->last_name,
            'email' => (string) $user->email,
            'role_code' => $roles->get($user->id),
            'photo_url' => $user->profile_photo_url,
        ];

        return response()->json(['data' => [
            'members' => $members->map(fn (User $user) => [
                ...$account($user),
                'id' => $user->id,
                'name' => $user->name,
                'position' => (string) $positions->get($user->id),
            ])->values(),
            'heads' => collect($heads)->map(fn (array $head, int $unitId) => [
                ...$account($head['user']),
                'office_code' => $codes->get($unitId),
                'id' => $head['user']->id,
                'name' => $head['user']->name,
            ])->values(),
        ]]);
    }

    /**
     * The current employees, for the portal to pick a background investigator
     * from. Every active account for now; to be narrowed to the investigators
     * committee once there is one.
     */
    public function employees(): JsonResponse
    {
        return response()->json(['data' => User::query()
            ->where('status', UserStatus::Active)
            ->whereNotNull('email')
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['name', 'email', 'position', 'profile_photo_path'])
            ->map(fn (User $user) => [...$user->only(['name', 'email', 'position']), 'photo_url' => $user->profile_photo_url])]);
    }

    /**
     * The active staff who hold a role in the Recruitment Portal (its Admin and
     * HRMPSB roles), for the portal's Users page. This is who IMIS lets in with
     * that role; every other employee signs in as an applicant and is not listed.
     * Matches what the sign-in hand-off sends (LegacySso::redeemHub), so the list
     * never disagrees with who can sign in.
     */
    public function users(): JsonResponse
    {
        $application = Application::query()->where('short_name', config('recruitment.application'))->first();

        if (! $application) {
            return response()->json(['data' => []]);
        }

        $users = ApplicationAccess::query()
            ->where('application_id', $application->id)
            ->with(['role:id,name,code', 'user.organizationalUnit:id,code,name'])
            ->get()
            ->filter(fn (ApplicationAccess $access) => $access->user?->status === UserStatus::Active && $access->role?->code)
            ->map(fn (ApplicationAccess $access) => [
                'id' => $access->user->id,
                'fname' => (string) ($access->user->legacyFirstName() ?? $access->user->name),
                'mname' => (string) $access->user->middle_name,
                'lname' => (string) $access->user->last_name,
                'email' => (string) $access->user->email,
                'position' => (string) $access->user->position,
                'role' => $access->role->name,
                'role_code' => $access->role->code,
                'office_name' => $access->user->organizationalUnit?->name,
                'office_code' => $access->user->organizationalUnit?->code,
                'photo_url' => $access->user->profile_photo_url,
            ])
            ->sortBy(fn (array $row) => mb_strtolower($row['lname'].' '.$row['fname']))
            ->values();

        return response()->json(['data' => $users]);
    }

    /**
     * The Appointing Authority picked someone for an item. Recorded as pending
     * for HR; repeating the call for the same vacancy updates it.
     */
    public function selection(Request $request, PlantillaItem $item): JsonResponse
    {
        $data = $request->validate([
            'recruitment_vacancy_id' => ['required', 'integer'],
            'applicant_name' => ['required', 'string', 'max:255'],
            'applicant_email' => ['nullable', 'email', 'max:255'],
            'selected_on' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($item->isAbolished()) {
            return response()->json(['message' => 'This item is abolished.'], 422);
        }

        $selection = $item->selections()->updateOrCreate(
            ['recruitment_vacancy_id' => $data['recruitment_vacancy_id']],
            [...$data, 'status' => PlantillaSelection::PENDING],
        );

        return response()->json(['id' => $selection->id], $selection->wasRecentlyCreated ? 201 : 200);
    }
}
