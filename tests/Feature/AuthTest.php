<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Totp;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private const PASSWORD = 'correct horse battery';

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_sign_in_and_sign_out(): void
    {
        $user = User::factory()->create(['email' => 'jan@example.com']);
        $this->post('/login', ['email' => ' Jan@Example.com ', 'password' => self::PASSWORD])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'actor' => 'jan@example.com']);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_password_unknown_user_and_disabled_account_get_the_same_answer(): void
    {
        User::factory()->create(['email' => 'jan@example.com']);
        User::factory()->create(['email' => 'off@example.com', 'is_active' => false]);
        foreach ([['jan@example.com', 'wrong'], ['nobody@example.com', self::PASSWORD], ['off@example.com', self::PASSWORD]] as [$email, $password]) {
            $this->from('/login')->post('/login', ['email' => $email, 'password' => $password])
                ->assertRedirect('/login')->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
            $this->assertGuest();
        }
        $this->assertSame(3, AuditLog::query()->where('action', 'login.failed')->count());
    }

    public function test_password_guessing_is_throttled(): void
    {
        User::factory()->create(['email' => 'jan@example.com']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'jan@example.com', 'password' => 'wrong'])->assertStatus(302);
        }
        $this->post('/login', ['email' => 'jan@example.com', 'password' => self::PASSWORD])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_a_disabled_account_is_signed_out_on_its_next_request(): void
    {
        $user = $this->signIn();
        $user->update(['is_active' => false]);
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_two_factor_enrolment_and_sign_in(): void
    {
        $user = $this->signIn();
        $this->post('/account/two-factor')->assertRedirect();
        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotNull($secret);
        $this->get('/account')->assertOk()->assertSee('data:image/svg+xml;base64,', false);

        $this->post('/account/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $response = $this->post('/account/two-factor/confirm', ['code' => Totp::code($secret, Totp::step())]);
        $response->assertSessionHas('recovery_codes');
        $recovery = session('recovery_codes');
        $this->assertCount(8, $recovery);
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->post('/logout');

        // Password alone is not enough any more.
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->get('/two-factor')->assertOk();
        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        // The code used to enrol cannot be replayed; the next one works.
        $this->post('/two-factor', ['code' => Totp::code($secret, Totp::step())])->assertSessionHasErrors('code');
        $this->post('/two-factor', ['code' => Totp::code($secret, Totp::step() + 1)])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        // A recovery code works once.
        Cache::flush(); // the tries above used up this minute's rate limit
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => $recovery[0]])->assertRedirect('/');
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => $recovery[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_second_step_cannot_be_reached_without_the_password(): void
    {
        $this->get('/two-factor')->assertRedirect('/login');
        $this->post('/two-factor', ['code' => '123456'])->assertRedirect('/login');
    }

    public function test_mandatory_two_factor_holds_users_on_their_account_page(): void
    {
        config(['cdn.require_2fa' => true]);
        $this->signIn();
        $this->get('/')->assertRedirect('/account');
        $this->get('/account')->assertOk();
    }

    public function test_changing_the_password(): void
    {
        $user = $this->signIn();
        $this->put('/account/password', ['current_password' => 'wrong', 'password' => 'a new long password', 'password_confirmation' => 'a new long password'])
            ->assertSessionHasErrors('current_password');
        $this->put('/account/password', ['current_password' => self::PASSWORD, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put('/account/password', ['current_password' => self::PASSWORD, 'password' => 'a new long password', 'password_confirmation' => 'a new long password'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('a new long password', $user->fresh()->password));
    }
}
