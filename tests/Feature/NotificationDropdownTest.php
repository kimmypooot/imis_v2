<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ActivityUpdate;
use App\Notifications\HrUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationDropdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_read_the_dropdown(): void
    {
        $this->getJson('/notifications/recent')->assertUnauthorized();
    }

    public function test_the_dropdown_lists_only_my_latest_eight_newest_first(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        foreach (range(1, 10) as $number) {
            $me->notify(new HrUpdate("Mine {$number}", 'Message', '/my/payslips'));
        }
        $other->notify(new HrUpdate('Not mine', 'Message', '/my/payslips'));

        $response = $this->actingAs($me)->getJson('/notifications/recent')->assertOk();

        $response->assertJsonCount(8, 'notifications');
        $response->assertJsonPath('unread', 10);
        $this->assertNotContains('Not mine', array_column($response->json('notifications'), 'title'));
        $this->assertFalse($response->json('notifications.0.read'));
        $this->assertSame('HR requests', $response->json('notifications.0.kind_label'));
    }

    public function test_the_page_loads_thirty_at_a_time_so_older_ones_stay_reachable(): void
    {
        $me = User::factory()->create();
        foreach (range(1, 35) as $number) {
            $me->notify(new HrUpdate("Mine {$number}", 'Message', '/my/payslips'));
        }

        $this->actingAs($me)->get('/notifications')->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Notifications')
            ->has('notifications.data', 30)
            ->where('unread', 35));

        $this->actingAs($me)->get('/notifications?page=2')->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 5));
    }

    public function test_the_page_filters_by_kind_and_unread_on_the_server(): void
    {
        $me = User::factory()->create();
        $me->notify(new HrUpdate('Payslip approved', 'Message', '/my/payslips'));
        $me->notify(new ActivityUpdate('Activity returned', 'Message', '/activities/manage'));
        $me->notifications()->where('data->title', 'Payslip approved')->first()->markAsRead();

        $this->actingAs($me)->get('/notifications')->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 2)
            ->where('kinds', [
                ['key' => 'hr', 'label' => 'HR requests', 'count' => 1],
                ['key' => 'activities', 'label' => 'Calendar of Activities', 'count' => 1],
            ]));

        $this->actingAs($me)->get('/notifications?kind=hr')->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 1)
            ->where('notifications.data.0.title', 'Payslip approved')
            ->where('filters.kind', 'hr'));

        $this->actingAs($me)->get('/notifications?unread=1')->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 1)
            ->where('notifications.data.0.title', 'Activity returned'));

        // An unknown kind is ignored rather than showing nothing.
        $this->actingAs($me)->get('/notifications?kind=nope')->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 2)
            ->where('filters.kind', null));
    }

    public function test_one_can_be_marked_read_or_unread_without_opening_it_but_only_your_own(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $me->notify(new HrUpdate('Mine', 'Message', '/my/payslips'));
        $other->notify(new HrUpdate('Theirs', 'Message', '/my/payslips'));
        $mine = $me->notifications()->sole();

        $this->actingAs($me)->patch("/notifications/{$mine->id}/read")->assertRedirect();
        $this->assertNotNull($mine->fresh()->read_at);

        $this->actingAs($me)->patch("/notifications/{$mine->id}/read")->assertRedirect();
        $this->assertNull($mine->fresh()->read_at);

        $this->actingAs($me)->patch('/notifications/'.$other->notifications()->sole()->id.'/read')->assertNotFound();
        $this->assertNull($other->notifications()->sole()->read_at);
    }
}
