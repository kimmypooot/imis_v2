<?php

namespace Tests\Feature;

use App\Enums\AuditEvent;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * HR → HR Settings: HRD changes the Human Resources settings group
 * (`hr_settings.manage`) without System Settings, and nothing else.
 */
class HrSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingSeeder::class);
    }

    public function test_hr_settings_need_the_permission(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/hr/settings')->assertForbidden();
        $this->actingAs(User::factory()->create())->put('/admin/hr/settings', ['settings' => ['attention_urgent_after_days' => 5]])->assertForbidden();

        $this->assertSame(3, Settings::get('attention_urgent_after_days'));
    }

    public function test_hr_sees_only_the_human_resources_group(): void
    {
        $this->actingAs($this->hrUser())->get('/admin/hr/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/HR/Settings/Index')
                ->where('group.key', 'human_resources')
                ->where('group.settings', fn ($settings) => collect($settings)->pluck('key')->contains('attention_dtr_sign_due_day')
                    && ! collect($settings)->pluck('key')->contains('portal_welcome_message')));
    }

    public function test_hr_saves_a_reminder_setting_and_it_is_audited(): void
    {
        $this->actingAs($this->hrUser())->put('/admin/hr/settings', ['settings' => ['attention_urgent_after_days' => 5]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(5, Settings::get('attention_urgent_after_days'));
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::SettingUpdated)->count());
    }

    public function test_the_page_explains_this_months_reminders_and_lists_recent_changes(): void
    {
        // December 2026: the default is the 5th calendar day (ROO No. 299, s. 2026), a Saturday; counted in working days it is Monday the 7th.
        $this->travelTo('2026-12-02 09:00:00');
        $hr = $this->hrUser();
        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['attention_urgent_after_days' => 5]]);

        $this->actingAs($hr)->get('/admin/hr/settings')
            ->assertInertia(fn (Assert $page) => $page
                ->where('reminders.urgent_after_days', 5)
                ->where('reminders.dtr_due_day', 5)
                ->where('reminders.dtr_due_basis', 'calendar')
                ->where('reminders.dtr_due', '2026-12-05')
                ->where('reminders.dtr_month', 'November 2026')
                ->has('history', 1)
                ->where('history.0.setting', 'Reminders: days before an item turns red')
                ->where('history.0.from', '3')
                ->where('history.0.to', '5')
                ->where('history.0.by', $hr->name));
    }

    public function test_hr_cannot_change_a_setting_outside_human_resources_or_out_of_range(): void
    {
        $hr = $this->hrUser();

        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['portal_welcome_message' => 'Hello']])
            ->assertSessionHasErrors('settings.portal_welcome_message');
        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['attention_dtr_sign_due_day' => 40]])
            ->assertSessionHasErrors('settings.attention_dtr_sign_due_day');

        $this->assertNotSame('Hello', Setting::query()->where('key', 'portal_welcome_message')->value('value'));
        $this->assertSame(5, Settings::get('attention_dtr_sign_due_day'));
    }

    public function test_the_dtr_due_day_can_be_changed_and_counted_in_working_days(): void
    {
        $this->travelTo('2026-12-02 09:00:00');
        $hr = $this->hrUser();

        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['attention_dtr_sign_due_basis' => 'working']])->assertSessionHasNoErrors();
        $this->actingAs($hr)->get('/admin/hr/settings')->assertInertia(fn (Assert $page) => $page->where('reminders.dtr_due', '2026-12-07'));

        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['attention_dtr_sign_due_basis' => 'calendar', 'attention_dtr_sign_due_day' => 10]])->assertSessionHasNoErrors();
        $this->actingAs($hr)->get('/admin/hr/settings')->assertInertia(fn (Assert $page) => $page->where('reminders.dtr_due', '2026-12-10'));
    }

    public function test_certifying_officer_position_is_one_of_its_options_or_unset(): void
    {
        $hr = $this->hrUser();

        $this->actingAs($hr)->get('/admin/hr/settings')->assertInertia(fn (Assert $page) => $page
            ->where('group.settings', fn ($settings) => collect($settings)->firstWhere('key', 'hr_certifying_officer_position')['options'] === [
                'Chief Personnel Specialist (Chief Human Resource Specialist), Human Resource Division',
                'Director IV',
                'Director III',
            ]));

        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['hr_certifying_officer_position' => 'Regional Director']])
            ->assertSessionHasErrors('settings.hr_certifying_officer_position');

        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['hr_certifying_officer_position' => 'Director IV']])
            ->assertSessionHasNoErrors();
        $this->assertSame('Director IV', Settings::get('hr_certifying_officer_position'));

        $this->actingAs($hr)->put('/admin/hr/settings', ['settings' => ['hr_certifying_officer_position' => '']])
            ->assertSessionHasNoErrors();
        $this->assertNull(Settings::get('hr_certifying_officer_position'));
    }

    private function hrUser(): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'hr_settings.manage'], ['display_name' => 'HR settings']));
        $user->roles()->attach($role);

        return $user;
    }
}
