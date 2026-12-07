<?php

namespace Tests\Feature\Activities;

use App\Enums\ActivityStatus;
use App\Models\Activity;
use App\Models\ActivityMove;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ActivityUpdate;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RegionalOfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Calendar of Activities over HTTP: who may view, post, edit and curate,
 * the bell notifications PALD's return and removal send, clash warnings
 * and the audit trail.
 */
class ActivityHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_leave_shown_is_the_division_unless_a_director_asks_for_all(): void
    {
        $this->seed(LeaveTypeSeeder::class);
        [$office, $other] = OrganizationalUnit::factory()->count(2)->create();
        foreach ([$office, $other] as $unit) {
            LeaveApplication::query()->create([
                'employee_id' => Employee::factory()->for(User::factory()->state(['organizational_unit_id' => $unit->id]))->create()->id,
                'leave_type_id' => LeaveType::query()->where('code', 'VL')->sole()->id,
                'date_from' => '2027-03-10',
                'date_to' => '2027-03-10',
                'days' => 1,
                'status' => 'approved',
            ]);
        }
        $staff = $this->userWith(['activities.view'], $office);
        $director = $this->userWith(['activities.view'], $office);
        $director->update(['position' => 'Director IV']);

        $shown = fn (User $user, string $query, int $count, bool $all) => $this->actingAs($user)->get('/activities?month=2027-03'.$query)
            ->assertInertia(fn ($page) => $page->has('leave', $count)->where('allLeave', $all));

        $shown($staff, '&leave=all', 1, false);
        $shown($director, '', 1, false);
        $shown($director, '&leave=all', 2, true);
    }

    public function test_staff_can_view_but_not_post(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id]);
        $staff = $this->userWith(['activities.view'], $office);

        $this->actingAs($staff)->get('/activities?month=2027-03')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Activities/Index')->has('activities', 1));
        $this->actingAs($staff)->getJson("/activities/{$activity->id}")
            ->assertOk()
            ->assertJsonPath('activity.title', $activity->title);

        $this->actingAs($staff)->post('/activities', $this->form($office))->assertForbidden();
        $this->actingAs($staff)->put("/activities/{$activity->id}", ['title' => 'Changed'])->assertForbidden();
        $this->assertSame(1, Activity::query()->count());
    }

    public function test_index_props_for_the_month(): void
    {
        Holiday::query()->firstOrCreate(['date' => '2000-12-25', 'name' => 'Christmas Day'], ['type' => 'regular', 'repeats_annually' => true]);
        $office = OrganizationalUnit::factory()->create();
        Activity::factory()->dated('2025-12-10')->create(['organizational_unit_id' => $office->id]);
        Activity::factory()->dated('2025-11-28', '2025-12-02')->create(['organizational_unit_id' => $office->id]);
        Activity::factory()->monthOnly(2025, 12)->create(['organizational_unit_id' => $office->id]);
        Activity::factory()->dated('2026-01-05')->create(['organizational_unit_id' => $office->id]);
        $staff = $this->userWith(['activities.view'], $office);

        $this->actingAs($staff)->get('/activities?month=2025-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Activities/Index')
                ->where('month', '2025-12')
                ->where('view', 'grid')
                ->has('activities', 3)
                ->where('holidays', fn ($holidays) => collect($holidays)->contains(fn ($holiday) => $holiday['date'] === '2025-12-25' && $holiday['name'] === 'Christmas Day' && $holiday['day_off'] === true))
                ->where('canPost', false)
                ->where('canManage', false)
                ->where('postOffices', [])
                ->where('sheet', null));
    }

    public function test_list_view_includes_the_sheet(): void
    {
        $office = OrganizationalUnit::factory()->create();
        Activity::factory()->dated('2025-12-10')->create(['organizational_unit_id' => $office->id, 'title' => 'Year-end review']);
        Activity::factory()->monthOnly(2025, 12)->create(['organizational_unit_id' => $office->id, 'title' => 'Some time in December']);
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);

        $this->actingAs($poster)->get('/activities?month=2025-12&view=list')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Activities/Index')
                ->where('view', 'list')
                ->where('sheet.title', 'CSC RO VIII CALENDAR OF ACTIVITIES for DECEMBER 2025')
                ->where('sheet.days', fn ($days) => $this->sheetActivities($days) === ['Year-end review'])
                ->where('sheet.tba.0.activity', 'Some time in December')
                ->where('canPost', true)
                ->has('postOffices', 1)
                ->where('postOffices.0.id', $office->id));
    }

    public function test_office_filter_mine(): void
    {
        $mine = OrganizationalUnit::factory()->create();
        $other = OrganizationalUnit::factory()->create();
        Activity::factory()->dated('2025-12-10')->create(['organizational_unit_id' => $mine->id, 'title' => 'Ours']);
        Activity::factory()->dated('2025-12-11')->create(['organizational_unit_id' => $other->id, 'title' => 'Theirs']);
        $staff = $this->userWith(['activities.view'], $mine);

        $this->actingAs($staff)->get('/activities?month=2025-12&office=mine&view=list')
            ->assertInertia(fn ($page) => $page
                ->where('filters.office', 'mine')
                ->has('activities', 1)
                ->where('activities.0.title', 'Ours')
                ->where('sheet.days', fn ($days) => $this->sheetActivities($days) === ['Ours']));
    }

    /**
     * The activity titles on a sheet's date rows, leaving out holiday rows.
     *
     * @param  iterable<int, array<string, mixed>>  $days
     * @return array<int, string>
     */
    private function sheetActivities(iterable $days): array
    {
        return collect($days)->flatMap(fn ($day) => $day['rows'])
            ->reject(fn ($row) => $row['time'] === 'HOLIDAY')
            ->pluck('activity')->values()->all();
    }

    public function test_poster_posts_for_their_own_office_only(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $other = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);

        $this->actingAs($poster)->post('/activities', $this->form($office))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->actingAs($poster)->post('/activities', $this->form($other))->assertForbidden();

        $this->assertSame([$office->id], Activity::query()->pluck('organizational_unit_id')->all());
    }

    public function test_poster_without_an_office_gets_a_validation_error(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], null);

        $this->actingAs($poster)->post('/activities', $this->form($office))
            ->assertSessionHasErrors('organizational_unit_id');

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_leyte_i_poster_cannot_edit_leyte_ii_activity(): void
    {
        $this->seed(RegionalOfficeSeeder::class);
        $leyteOne = OrganizationalUnit::query()->where('code', 'LFO-I')->firstOrFail();
        $leyteTwo = OrganizationalUnit::query()->where('code', 'LFO-II')->firstOrFail();
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $leyteTwo->id]);
        $poster = $this->userWith(['activities.view', 'activities.post'], $leyteOne);

        $this->actingAs($poster)->put("/activities/{$activity->id}", ['title' => 'Changed'])->assertForbidden();
        $this->actingAs($poster)->post("/activities/{$activity->id}/cancel", ['reason' => 'No'])->assertForbidden();
        $this->actingAs($poster)->post("/activities/{$activity->id}/done")->assertForbidden();

        $this->assertNotSame('Changed', $activity->fresh()->title);
    }

    public function test_curator_can_edit_any_office_and_return_and_remove(): void
    {
        Notification::fake();
        $office = OrganizationalUnit::factory()->create();
        $curator = $this->userWith(['activities.view', 'activities.post', 'activities.manage'], OrganizationalUnit::factory()->create());
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id]);

        $this->actingAs($curator)->put("/activities/{$activity->id}", ['title' => 'Renamed by PALD'])->assertRedirect();
        $this->assertSame('Renamed by PALD', $activity->fresh()->title);

        $this->actingAs($curator)->post("/activities/{$activity->id}/return", ['note' => 'Fix the venue'])->assertRedirect();
        $this->assertSame('Fix the venue', $activity->fresh()->returned_note);

        $this->actingAs($curator)->delete("/activities/{$activity->id}", ['reason' => 'Duplicate'])->assertRedirect();
        $this->assertSoftDeleted($activity);
        $this->assertSame('Duplicate', Activity::withTrashed()->find($activity->id)->removed_reason);
    }

    public function test_poster_cannot_return_or_remove(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id]);

        $this->actingAs($poster)->post("/activities/{$activity->id}/return", ['note' => 'x'])->assertForbidden();
        $this->actingAs($poster)->delete("/activities/{$activity->id}", ['reason' => 'x'])->assertForbidden();
    }

    public function test_return_and_remove_notify_the_offices_posters_and_creator(): void
    {
        Notification::fake();
        $office = OrganizationalUnit::factory()->create();
        $creator = $this->userWith(['activities.view', 'activities.post'], $office);
        $otherPoster = $this->userWith(['activities.view', 'activities.post'], $office);
        $inactivePoster = $this->userWith(['activities.view', 'activities.post'], $office);
        $inactivePoster->forceFill(['status' => 'inactive'])->save();
        $elsewhere = $this->userWith(['activities.view', 'activities.post'], OrganizationalUnit::factory()->create());
        $curator = $this->userWith(['activities.view', 'activities.manage'], null);
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id, 'created_by' => $creator->id]);

        $this->actingAs($curator)->post("/activities/{$activity->id}/return", ['note' => 'Fix the venue'])->assertRedirect();

        Notification::assertSentToTimes($creator, ActivityUpdate::class, 1);
        Notification::assertSentToTimes($otherPoster, ActivityUpdate::class, 1);
        Notification::assertNotSentTo([$inactivePoster, $elsewhere, $curator], ActivityUpdate::class);
        Notification::assertSentTo($creator, ActivityUpdate::class, fn (ActivityUpdate $notification) => $notification->toArray($creator)['url'] === '/activities?month=2027-03');

        $this->actingAs($curator)->delete("/activities/{$activity->id}", ['reason' => 'Duplicate'])->assertRedirect();

        Notification::assertSentToTimes($creator, ActivityUpdate::class, 2);
        Notification::assertSentToTimes($otherPoster, ActivityUpdate::class, 2);
    }

    public function test_moving_without_a_reason_is_a_validation_error(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id]);

        $this->actingAs($poster)->put("/activities/{$activity->id}", ['starts_on' => '2027-03-12', 'ends_on' => '2027-03-12'])
            ->assertSessionHasErrors('move_reason');
        $this->actingAs($poster)->post("/activities/{$activity->id}/move", ['starts_on' => '2027-03-12'])
            ->assertSessionHasErrors('move_reason');
        $this->assertSame('2027-03-10', $activity->fresh()->starts_on->toDateString());

        $this->actingAs($poster)->post("/activities/{$activity->id}/move", ['starts_on' => '2027-03-12', 'move_reason' => 'Venue taken'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-03-12', $activity->fresh()->starts_on->toDateString());
        $this->assertSame('Venue taken', ActivityMove::query()->value('reason'));
    }

    public function test_saving_a_clash_warns_but_saves(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $existing = Activity::factory()->dated('2027-03-10')->create(['venue' => 'Conference Room', 'title' => 'Staff meeting']);

        $this->actingAs($poster)->post('/activities', $this->form($office, ['venue' => ' conference room ']))
            ->assertRedirect()
            ->assertSessionHas('clashes', fn (array $clashes) => count($clashes) === 1 && $clashes[0]['title'] === 'Staff meeting' && $clashes[0]['date'] === '2027-03-10');

        $this->assertSame(2, Activity::query()->count());

        // On an edit the activity's own stored values count, not only the
        // fields sent, and it never clashes with itself.
        $mine = Activity::query()->whereKeyNot($existing->id)->firstOrFail();
        $this->actingAs($poster)->put("/activities/{$mine->id}", ['title' => 'Renamed'])
            ->assertSessionHas('clashes', fn (array $clashes) => count($clashes) === 1 && $clashes[0]['title'] === 'Staff meeting');
    }

    public function test_storing_with_a_repeat_creates_the_series(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);

        $this->actingAs($poster)->post('/activities', $this->form($office, [
            'starts_on' => '2027-03-01',
            'ends_on' => null,
            'repeat' => ['frequency' => 'weekly', 'interval' => 1, 'weekday' => 1, 'until' => '2027-03-31', 'skip_holidays' => false],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['2027-03-01', '2027-03-08', '2027-03-15', '2027-03-22', '2027-03-29'], Activity::query()->orderBy('starts_on')->get()->map(fn (Activity $activity) => $activity->starts_on->toDateString())->all());
        $this->assertDatabaseHas('audit_logs', ['event' => 'activity.series_saved', 'actor_id' => $poster->id]);

        // The details carry the repeat rule, for a "this and the following" edit.
        $this->actingAs($poster)->getJson('/activities/'.Activity::query()->value('id'))
            ->assertJsonPath('activity.series.frequency', 'weekly')
            ->assertJsonPath('activity.series.weekday', 1)
            ->assertJsonPath('activity.series.until', '2027-03-31');
    }

    public function test_a_monthly_repeat_takes_a_day_or_a_weekday_not_both(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);

        $this->actingAs($poster)->post('/activities', $this->form($office, [
            'repeat' => ['frequency' => 'monthly', 'day_of_month' => 5, 'nth_weekday' => 1, 'weekday' => 1],
        ]))->assertSessionHasErrors('repeat');

        $this->actingAs($poster)->post('/activities', $this->form($office, [
            'repeat' => ['frequency' => 'daily', 'interval' => 2],
        ]))->assertSessionHasErrors('repeat.interval');

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_editing_this_and_the_following_updates_the_series(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $this->actingAs($poster)->post('/activities', $this->form($office, [
            'starts_on' => '2027-03-01',
            'ends_on' => null,
            'repeat' => ['frequency' => 'weekly', 'weekday' => 1, 'until' => '2027-03-31', 'skip_holidays' => false],
        ]));
        $third = Activity::query()->whereDate('starts_on', '2027-03-15')->firstOrFail();

        $this->actingAs($poster)->put("/activities/{$third->id}", ['title' => 'New title', 'scope' => 'following'])
            ->assertSessionHasNoErrors();

        $titles = Activity::query()->orderBy('starts_on')->pluck('title', 'starts_on')->mapWithKeys(fn ($title, $date) => [substr($date, 0, 10) => $title]);
        $this->assertSame('Quarterly planning', $titles['2027-03-08']);
        $this->assertSame('New title', $titles['2027-03-15']);
        $this->assertSame('New title', $titles['2027-03-29']);
        $this->assertSame(5, Activity::query()->whereNotNull('series_id')->count());
    }

    public function test_following_edit_can_switch_a_monthly_series_from_day_of_month_to_nth_weekday(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $this->actingAs($poster)->post('/activities', $this->form($office, [
            'starts_on' => '2027-03-01',
            'ends_on' => null,
            'repeat' => ['frequency' => 'monthly', 'day_of_month' => 5, 'until' => '2027-08-31', 'skip_holidays' => false],
        ]))->assertSessionHasNoErrors();
        $may = Activity::query()->whereDate('starts_on', '2027-05-05')->firstOrFail();

        $this->actingAs($poster)->put("/activities/{$may->id}", [
            'scope' => 'following',
            'repeat' => ['frequency' => 'monthly', 'nth_weekday' => 1, 'weekday' => 2],
        ])->assertSessionHasNoErrors();

        // Kept before 5 May; from then on, the 1st Tuesday (4 May is before the edited date).
        $this->assertSame(
            ['2027-03-05', '2027-04-05', '2027-06-01', '2027-07-06', '2027-08-03'],
            Activity::query()->orderBy('starts_on')->get()->map(fn (Activity $activity) => $activity->starts_on->toDateString())->all(),
        );
    }

    public function test_each_action_is_audited(): void
    {
        Notification::fake();
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $curator = $this->userWith(['activities.view', 'activities.manage'], null);

        $this->actingAs($poster)->post('/activities', $this->form($office));
        $activity = Activity::query()->firstOrFail();
        $this->actingAs($poster)->put("/activities/{$activity->id}", ['title' => 'Renamed']);
        $this->actingAs($poster)->post("/activities/{$activity->id}/move", ['starts_on' => '2027-03-11', 'move_reason' => 'Clash']);
        $this->actingAs($poster)->post("/activities/{$activity->id}/done");

        $other = Activity::factory()->dated('2027-03-12')->create(['organizational_unit_id' => $office->id]);
        $this->actingAs($poster)->post("/activities/{$other->id}/cancel", ['reason' => 'No budget']);
        $this->actingAs($curator)->post("/activities/{$other->id}/return", ['note' => 'Say why']);
        $this->actingAs($curator)->delete("/activities/{$other->id}", ['reason' => 'Duplicate']);

        foreach ([
            'activity.saved' => 2,
            'activity.moved' => 1,
            'activity.done' => 1,
            'activity.cancelled' => 1,
            'activity.returned' => 1,
            'activity.removed' => 1,
        ] as $event => $count) {
            $this->assertSame($count, $this->auditCount($event), $event);
        }
        $this->assertSame(ActivityStatus::Done, $activity->fresh()->status);
    }

    public function test_today_is_the_manila_date(): void
    {
        $this->travelTo(Carbon::parse('2025-12-01 16:30', 'UTC'));
        $staff = $this->userWith(['activities.view'], OrganizationalUnit::factory()->create());

        $this->actingAs($staff)->get('/activities?month=2025-12')
            ->assertInertia(fn ($page) => $page->where('today', '2025-12-02'));
    }

    public function test_a_date_change_through_edit_is_audited_as_a_move(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id]);

        $this->actingAs($poster)->put("/activities/{$activity->id}", ['starts_on' => '2027-03-12', 'ends_on' => '2027-03-12', 'move_reason' => 'Venue taken'])
            ->assertSessionHasNoErrors();
        $this->actingAs($poster)->put("/activities/{$activity->id}", ['title' => 'Renamed'])
            ->assertSessionHasNoErrors();

        // One entry per edit: the date change shows once, as a move; the rename as a save.
        $this->assertSame(1, $this->auditCount('activity.saved'));
        $this->assertSame(1, $this->auditCount('activity.moved'));
        $this->assertStringContainsString('Venue taken', DB::table('audit_logs')->where('event', 'activity.moved')->value('description'));
    }

    public function test_giving_a_month_only_activity_its_date_by_move_has_no_dangling_reason_in_the_audit(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $activity = Activity::factory()->create(['organizational_unit_id' => $office->id, 'year' => 2027, 'month' => 3, 'starts_on' => null, 'ends_on' => null, 'status' => 'planned', 'title' => 'Planning workshop']);

        $this->actingAs($poster)->post("/activities/{$activity->id}/move", ['starts_on' => '2027-03-12'])->assertSessionHasNoErrors();

        $this->assertSame('Moved the activity "Planning workshop" to 2027-03-12', DB::table('audit_logs')->where('event', 'activity.moved')->value('description'));
    }

    public function test_the_edit_form_cannot_redate_a_cancelled_or_done_activity(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);

        foreach (['cancelled', 'done'] as $status) {
            $activity = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id, 'status' => $status]);

            $this->actingAs($poster)->put("/activities/{$activity->id}", ['starts_on' => '2027-03-12', 'ends_on' => '2027-03-12', 'move_reason' => 'Rescheduled'])
                ->assertSessionHasErrors('activity');

            $this->assertSame('2027-03-10', $activity->fresh()->starts_on->toDateString());
            $this->assertSame(0, $activity->moves()->count());
        }
    }

    public function test_office_sees_its_removed_activities_with_the_reason(): void
    {
        $office = OrganizationalUnit::factory()->create();
        $elsewhere = OrganizationalUnit::factory()->create();
        $poster = $this->userWith(['activities.view', 'activities.post'], $office);
        $staff = $this->userWith(['activities.view'], $office);
        $curator = $this->userWith(['activities.view', 'activities.manage'], null);

        $ours = Activity::factory()->dated('2027-03-10')->create(['organizational_unit_id' => $office->id, 'title' => 'Our seminar']);
        $theirs = Activity::factory()->dated('2027-03-11')->create(['organizational_unit_id' => $elsewhere->id, 'title' => 'Their seminar']);
        Activity::factory()->dated('2027-04-02')->create(['organizational_unit_id' => $office->id])->delete();
        $this->actingAs($curator)->delete("/activities/{$ours->id}", ['reason' => 'Duplicate entry']);
        $this->actingAs($curator)->delete("/activities/{$theirs->id}", ['reason' => 'Wrong office']);

        $this->actingAs($poster)->get('/activities?month=2027-03')
            ->assertInertia(fn ($page) => $page
                ->has('removed', 1)
                ->where('removed.0.title', 'Our seminar')
                ->where('removed.0.date', '2027-03-10')
                ->where('removed.0.reason', 'Duplicate entry')
                ->whereNot('removed.0.removed_at', null));

        $this->actingAs($staff)->get('/activities?month=2027-03')
            ->assertInertia(fn ($page) => $page->where('removed', []));

        $this->actingAs($curator)->get('/activities?month=2027-03')
            ->assertInertia(fn ($page) => $page->has('removed', 2));
        $this->actingAs($curator)->get("/activities?month=2027-03&office={$elsewhere->id}")
            ->assertInertia(fn ($page) => $page->has('removed', 1)->where('removed.0.title', 'Their seminar'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(OrganizationalUnit $office, array $overrides = []): array
    {
        return [
            'organizational_unit_id' => $office->id,
            'title' => 'Quarterly planning',
            'responsible' => 'MSD',
            'participants' => 'All staff',
            'venue' => 'Board Room',
            'mode' => 'face_to_face',
            'starts_on' => '2027-03-10',
            'ends_on' => '2027-03-10',
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'all_day' => false,
            ...$overrides,
        ];
    }

    private function auditCount(string $event): int
    {
        return DB::table('audit_logs')->where('event', $event)->count();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWith(array $permissions, ?OrganizationalUnit $office): User
    {
        $user = User::factory()->create(['organizational_unit_id' => $office?->id]);
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            $role->permissions()->attach(
                Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]),
            );
        }

        $user->roles()->attach($role);

        return $user;
    }
}
