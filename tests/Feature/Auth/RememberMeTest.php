<?php

namespace Tests\Feature\Auth;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings\Settings;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RememberMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_without_remember_me_does_not_set_recaller_cookie(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    public function test_login_with_remember_me_sets_recaller_cookie(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertCookie(Auth::guard()->getRecallerName());
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_the_remember_cookie_lasts_the_configured_days(): void
    {
        $this->seed(SettingSeeder::class);
        Setting::query()->where('key', 'security_remember_days')->update(['value' => '3']);
        $user = User::factory()->create();

        $response = $this->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 'on']);

        $cookie = $response->getCookie(Auth::guard()->getRecallerName(), false);
        $this->assertEqualsWithDelta(now()->addDays(3)->getTimestamp(), $cookie->getExpiresTime(), 5);
    }

    public function test_zero_days_turns_keep_me_signed_in_off(): void
    {
        $this->seed(SettingSeeder::class);
        Setting::query()->where('key', 'security_remember_days')->update(['value' => '0']);
        $user = User::factory()->create();

        $response = $this->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 'on']);

        $this->assertAuthenticatedAs($user);
        $response->assertCookieMissing(Auth::guard()->getRecallerName());
        $this->post('/logout');
        $this->get('/login')->assertInertia(fn ($page) => $page->where('rememberDays', 0));
    }

    public function test_privileged_accounts_are_not_kept_signed_in_unless_allowed(): void
    {
        $this->seed(SettingSeeder::class);
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'payroll.manage'], ['display_name' => 'payroll.manage']));
        $user->roles()->attach($role);

        $response = $this->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 'on']);

        $this->assertAuthenticatedAs($user);
        $response->assertCookieMissing(Auth::guard()->getRecallerName());
        $this->assertSame(0, (int) session('auth.remembered'));

        $this->post('/logout');
        Setting::query()->where('key', 'security_remember_privileged')->update(['value' => '1']);
        Settings::flush();

        $this->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 'on'])
            ->assertCookie(Auth::guard()->getRecallerName());
    }

    public function test_a_kept_signed_in_browser_is_signed_out_once_the_policy_forbids_it(): void
    {
        $this->seed(SettingSeeder::class);
        $user = User::factory()->create();
        $recaller = Auth::guard()->getRecallerName();
        $cookie = $this->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 'on'])
            ->getCookie($recaller, false);
        $this->post('/logout');

        Setting::query()->where('key', 'security_remember_days')->update(['value' => '0']);
        Settings::flush();

        // A new browser carrying only the remember cookie.
        $this->flushSession()->withUnencryptedCookie($recaller, $cookie->getValue())->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }
}
