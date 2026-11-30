<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Accounts carried over from the legacy IMIS sign in with its default
 * password (12345). Signing in works, but IMIS holds them at the
 * required-change dialog on the dashboard until they choose a new one.
 */
class LegacyPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Their-Own-Pass-2026';

    public function test_signing_in_with_the_legacy_default_requires_a_new_password(): void
    {
        $user = User::factory()->create(['password' => '12345']);

        $this->post('/login', ['username' => $user->username, 'password' => '12345'])->assertRedirect(route('dashboard'));

        $this->assertTrue($user->fresh()->must_change_password);
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('passwordChange.reason', 'legacy')
                ->has('passwordChange.requirements'));
    }

    public function test_every_other_page_and_action_waits_for_the_new_password(): void
    {
        $user = User::factory()->create(['password' => '12345']);
        $this->post('/login', ['username' => $user->username, 'password' => '12345']);

        $this->get(route('account.notifications.edit'))->assertRedirect(route('dashboard'));
        $this->getJson('/dashboard')->assertForbidden();
        $this->put('/account/password', [
            'current_password' => '12345',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('passwordChange', null));
        $this->get(route('account.notifications.edit'))->assertOk();
    }

    public function test_the_new_password_cannot_be_the_legacy_default_again(): void
    {
        $user = User::factory()->create(['password' => '12345']);
        $this->post('/login', ['username' => $user->username, 'password' => '12345']);

        $this->put('/account/password', [
            'current_password' => '12345',
            'password' => '12345',
            'password_confirmation' => '12345',
        ])->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_only_the_legacy_default_triggers_it(): void
    {
        foreach ([self::NEW_PASSWORD, 'password', '123456'] as $password) {
            $user = User::factory()->create(['password' => $password]);

            $this->post('/login', ['username' => $user->username, 'password' => $password]);

            $this->assertFalse($user->fresh()->must_change_password, "Signing in with {$password}");
            $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('passwordChange', null));
            $this->post('/logout');
        }
    }
}
