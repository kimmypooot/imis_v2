<?php

namespace Tests\Feature\Admin;

use App\Enums\FeedbackType;
use App\Models\AuditLog;
use App\Models\EmailTemplate;
use App\Models\Feedback;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\FeedbackUpdate;
use App\Notifications\HrUpdate;
use App\Notifications\TestEmail;
use App\Support\Feedback\FeedbackNotifier;
use App\Support\Notifications\NotificationTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Email Templates → Notifications: each bell notification's title and
 * message, shared by the bell and the email.
 */
class NotificationTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_default_uses_only_its_own_placeholders(): void
    {
        foreach (NotificationTemplates::DEFINITIONS as $key => $definition) {
            preg_match_all('/\{([a-z_]+)\}/', $definition['title'].' '.$definition['message'], $matches);

            $this->assertSame([], array_diff($matches[1], NotificationTemplates::placeholders($key)), "Notification [{$key}] uses a placeholder it does not offer.");
            $this->assertContains($definition['group'], NotificationTemplates::GROUPS, "Notification [{$key}] is in an unknown group.");
        }
    }

    public function test_the_default_wording_is_unchanged_and_empty_clauses_leave_no_gaps(): void
    {
        $this->assertSame([
            'title' => 'Leave application approved – LV-2026-00001',
            'message' => 'Your application LV-2026-00001 was approved: 3 days with pay.',
        ], NotificationTemplates::render('leave_approved', ['reference_number' => 'LV-2026-00001', 'with_pay' => '3 days with pay', 'without_pay' => '', 'head_note' => '', 'signed_note' => '']));

        $this->set('email_include_remarks', true);
        $this->assertSame(
            'Your application LV-2026-00001 was approved: 3 days with pay, 1 day without pay. Note from the Head: Rest well. Signed electronically by Ana Reyes.',
            NotificationTemplates::render('leave_approved', ['reference_number' => 'LV-2026-00001', 'with_pay' => '3 days with pay', 'without_pay' => ', 1 day without pay', 'head_note' => 'Note from the Head: Rest well.', 'signed_note' => 'Signed electronically by Ana Reyes.'])['message'],
        );

        $this->assertSame(
            'Your request MON-2026-00002 was rejected.',
            NotificationTemplates::render('monetization_rejected', ['reference_number' => 'MON-2026-00002', 'remarks_note' => ''])['message'],
        );
    }

    public function test_the_offices_wording_reaches_the_bell_and_the_email(): void
    {
        Notification::fake();
        $admin = $this->userWith(['settings.view', 'settings.update']);

        $this->actingAs($admin)->put('/admin/notification-templates/feedback_replied', [
            'title' => 'We answered your {type}',
            'message' => 'See our answer to "{subject}" in {portal_name}.',
        ])->assertSessionHasNoErrors();

        $sender = User::factory()->create();
        $feedback = Feedback::factory()->create(['user_id' => $sender->id, 'type' => FeedbackType::Suggestion, 'subject' => 'Bigger fonts']);
        app(FeedbackNotifier::class)->replied($feedback);

        Notification::assertSentTo($sender, FeedbackUpdate::class, function (FeedbackUpdate $notification) use ($sender) {
            $bell = $notification->toArray($sender);

            return $bell['title'] === 'We answered your suggestion'
                && str_starts_with($bell['message'], 'See our answer to "Bigger fonts" in ')
                && $notification->toMail($sender)->subject === 'We answered your suggestion';
        });
        $this->assertTrue(AuditLog::query()->where('event', 'setting.email_template_updated')->where('description', 'like', '%notification "Reply to your feedback"%')->exists());

        $this->actingAs($admin)->delete('/admin/notification-templates/feedback_replied')->assertRedirect();
        $this->assertSame(0, EmailTemplate::query()->count());
        $this->assertSame('Reply to your suggestion', NotificationTemplates::render('feedback_replied', ['type' => 'suggestion', 'subject' => 'x'])['title']);
    }

    public function test_remarks_stay_out_of_the_email_unless_the_office_allows_them(): void
    {
        $user = User::factory()->create(['first_name' => 'Ana']);
        $values = ['reference_number' => 'PS-2026-00001', 'period' => 'May 2026', 'remarks_note' => 'Remarks: Your loan balance is under review.'];

        $notice = NotificationTemplates::render('payslip_rejected', $values);
        $notification = new HrUpdate(...$notice, url: '/my/payslips');
        $email = implode(' ', $notification->toMail($user)->introLines);

        $this->assertStringContainsString('Your loan balance is under review', $notification->toArray($user)['message']);
        $this->assertStringNotContainsString('loan balance', $email);
        $this->assertStringContainsString('to see the remarks)', $email);

        // Nothing to hide: the email says what the bell says.
        $this->assertArrayNotHasKey('emailMessage', NotificationTemplates::render('payslip_rejected', [...$values, 'remarks_note' => '']));

        $this->set('email_include_remarks', true);
        $this->assertArrayNotHasKey('emailMessage', NotificationTemplates::render('payslip_rejected', $values));
    }

    public function test_remarks_cannot_go_in_a_title_and_the_email_has_a_preview_line(): void
    {
        $admin = $this->userWith(['settings.view', 'settings.update']);

        $this->actingAs($admin)->put('/admin/notification-templates/leave_returned', ['title' => 'Returned: {remarks}', 'message' => 'See IMIS.'])
            ->assertSessionHasErrors('title');

        $html = (string) (new HrUpdate('Payslip ready', 'Your payslip for May 2026 is ready.', '/my/payslips'))->toMail(User::factory()->create())->render();
        $this->assertMatchesRegularExpression('/<div style="[^"]*display: ?none[^"]*"[^>]*>Your payslip for May 2026 is ready\./', $html);
    }

    public function test_unknown_placeholders_and_notifications_are_refused(): void
    {
        $admin = $this->userWith(['settings.view', 'settings.update']);

        $this->actingAs($admin)->put('/admin/notification-templates/leave_returned', ['title' => 'Returned', 'message' => 'Your {refrence_number} came back.'])
            ->assertSessionHasErrors('message');
        $this->actingAs($admin)->put('/admin/notification-templates/no_such_notice', ['title' => 'x', 'message' => 'y'])->assertNotFound();
        $this->assertSame(0, EmailTemplate::query()->count());
    }

    public function test_viewers_see_the_notifications_and_only_updaters_change_them(): void
    {
        $viewer = $this->userWith(['settings.view']);

        $this->actingAs($viewer)->get('/admin/email-templates')->assertInertia(fn (Assert $page) => $page
            ->has('notifications', count(NotificationTemplates::DEFINITIONS))
            ->where('notifications.0.key', 'leave_for_action')
            ->where('notifications.0.current.edited', false)
            ->where('notificationGroups', NotificationTemplates::GROUPS));

        $this->actingAs($viewer)->put('/admin/notification-templates/leave_returned', ['title' => 'x', 'message' => 'y'])->assertForbidden();
        $this->actingAs($viewer)->delete('/admin/notification-templates/leave_returned')->assertForbidden();
    }

    public function test_the_preview_shows_the_bell_and_the_email_and_a_test_goes_to_the_administrator(): void
    {
        Notification::fake();
        $admin = $this->userWith(['settings.view', 'settings.update']);

        $this->actingAs($admin)->postJson('/admin/notification-templates/payslip_approved/preview', ['title' => 'Payslip ready: {period}', 'message' => 'Open {reference_number}.'])
            ->assertOk()
            ->assertJsonPath('bell.title', 'Payslip ready: November 2026')
            ->assertJsonPath('bell.message', 'Open PS-2026-00045.')
            ->assertJsonPath('subject', 'Payslip ready: November 2026')
            ->assertJson(fn ($json) => $json->where('html', fn (string $html) => str_contains($html, 'Open PS-2026-00045.'))->etc());

        $this->actingAs($admin)->post('/admin/notification-templates/payslip_approved/test')->assertRedirect();
        Notification::assertSentTo(new AnonymousNotifiable, TestEmail::class, fn (TestEmail $mail, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === $admin->email);
    }

    private function set(string $key, mixed $value): void
    {
        $setting = Setting::query()->where('key', $key)->firstOrFail();
        $setting->value = $setting->type->serialize($value);
        $setting->save();
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        }

        $user->roles()->attach($role);

        return $user;
    }
}
