<?php

namespace Tests\Feature\Account;

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Account → Where you're signed in: people see and end their own sessions.
 */
class AccountSessionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
    }

    private function storeSession(User $user, string $id, array $payload = [], ?int $lastActivity = null): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36',
            'payload' => base64_encode(serialize($payload)),
            'last_activity' => $lastActivity ?? now()->getTimestamp(),
        ]);
    }

    public function test_a_person_sees_only_their_own_live_sessions(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->storeSession($user, 'mine-phone');
        $this->storeSession($user, 'mine-stale', lastActivity: now()->subHours(5)->getTimestamp());
        $this->storeSession($other, 'theirs');

        $this->actingAs($user)->get('/account/sessions')->assertInertia(fn (Assert $page) => $page
            ->component('Account/Sessions')
            ->has('sessions', 1)
            ->where('sessions.0.browser', 'Chrome on Windows')
            ->where('sessions.0.is_current', false));
    }

    public function test_one_other_session_can_be_ended_and_the_remember_token_is_rotated(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-token']);
        $this->storeSession($user, 'laptop');
        LoginHistory::query()->forceCreate(['user_id' => $user->id, 'username' => $user->username, 'session_id' => 'laptop', 'logged_in_at' => now()]);
        $key = hash('sha256', 'laptop');

        $this->actingAs($user)->delete("/account/sessions/{$key}")->assertSessionHas('status');

        $this->assertDatabaseMissing('sessions', ['id' => 'laptop']);
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
        $this->assertDatabaseHas('login_histories', ['session_id' => 'laptop', 'ended_by' => 'user']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.session_ended', 'actor_id' => $user->id]);
    }

    public function test_someone_elses_session_cannot_be_ended(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->storeSession($other, 'theirs');

        $this->actingAs($user)->delete('/account/sessions/'.hash('sha256', 'theirs'))->assertNotFound();

        $this->assertDatabaseHas('sessions', ['id' => 'theirs']);
    }

    public function test_sign_out_everywhere_else_ends_every_other_session_of_the_person_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->storeSession($user, 'laptop');
        $this->storeSession($user, 'phone');
        $this->storeSession($other, 'theirs');

        $this->actingAs($user)->delete('/account/sessions')->assertSessionHas('status');

        $this->assertDatabaseMissing('sessions', ['id' => 'laptop']);
        $this->assertDatabaseMissing('sessions', ['id' => 'phone']);
        $this->assertDatabaseHas('sessions', ['id' => 'theirs']);
    }

    public function test_guests_cannot_reach_it(): void
    {
        $this->get('/account/sessions')->assertRedirect('/login');
        $this->delete('/account/sessions')->assertRedirect('/login');
    }

    public function test_changing_your_own_password_ends_your_other_sessions_only(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-token']);
        $this->storeSession($user, 'laptop');
        $this->storeSession($user, 'phone');
        $this->storeSession(User::factory()->create(), 'someone-else');

        $this->actingAs($user)->from('/account/password')->put('/account/password', [
            'current_password' => 'password',
            'password' => 'A-brand-new-pass-482',
            'password_confirmation' => 'A-brand-new-pass-482',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'laptop']);
        $this->assertDatabaseMissing('sessions', ['id' => 'phone']);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else']);
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
    }

    public function test_resetting_a_password_by_email_ends_every_session(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-token']);
        $this->storeSession($user, 'stolen');
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'A-brand-new-pass-482',
            'password_confirmation' => 'A-brand-new-pass-482',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'stolen']);
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
    }
}
