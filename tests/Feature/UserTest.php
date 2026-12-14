<?php

namespace Tests\Feature;

use App\Models\Provider;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class UserTest extends TestCase
{
    public function test_only_admins_manage_users_and_read_the_audit_log(): void
    {
        $this->signIn('operator');
        $this->get('/users')->assertForbidden();
        $this->get('/audit')->assertForbidden();
        $this->post('/users', [])->assertForbidden();

        $this->signIn('admin');
        $this->get('/users')->assertOk();
        $this->get('/audit')->assertOk();
    }

    public function test_viewers_can_look_but_not_change(): void
    {
        $site = Site::factory()->create();
        $provider = Provider::factory()->create();
        $this->signIn('viewer');
        foreach (['/', "/sites/{$site->id}", "/sites/{$site->id}/dns", "/sites/{$site->id}/traffic", "/sites/{$site->id}/caching",
            "/sites/{$site->id}/tls", '/nodes', '/providers', '/account'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/sites/create')->assertForbidden();
        $this->post('/sites', ['domain' => 'example.com'])->assertForbidden();
        $this->post("/sites/{$site->id}/dns", [])->assertForbidden();
        $this->delete("/sites/{$site->id}")->assertForbidden();
        $this->post("/sites/{$site->id}/caching/purge", ['kind' => 'all'])->assertForbidden();
        $this->post('/nodes', [])->assertForbidden();
        $this->delete("/providers/{$provider->id}")->assertForbidden();
        $this->assertDatabaseCount('sites', 1);
    }

    public function test_an_admin_creates_edits_and_deletes_users(): void
    {
        $this->signIn();
        $this->get('/users/create')->assertOk();
        $this->post('/users', ['name' => 'Op', 'email' => 'Op@Example.com', 'role' => 'operator', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/users', ['name' => 'Op', 'email' => 'Op@Example.com', 'role' => 'operator',
            'password' => 'a long enough password', 'password_confirmation' => 'a long enough password'])->assertRedirect('/users');
        $user = User::query()->where('email', 'op@example.com')->firstOrFail();
        $this->assertSame('operator', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'subject' => 'op@example.com']);

        $this->get("/users/{$user->id}/edit")->assertOk();
        $this->put("/users/{$user->id}", ['name' => 'Op', 'email' => 'op@example.com', 'role' => 'viewer'])->assertRedirect('/users');
        $user->refresh();
        $this->assertSame('viewer', $user->role);
        $this->assertFalse($user->is_active);

        $this->delete("/users/{$user->id}")->assertRedirect('/users');
        $this->assertDatabaseMissing('users', ['email' => 'op@example.com']);
    }

    public function test_the_last_admin_cannot_lock_everyone_out(): void
    {
        $admin = $this->signIn();
        $this->put("/users/{$admin->id}", ['name' => 'A', 'email' => $admin->email, 'role' => 'viewer', 'is_active' => 1])->assertSessionHasErrors('role');
        $this->put("/users/{$admin->id}", ['name' => 'A', 'email' => $admin->email, 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->delete("/users/{$admin->id}")->assertSessionHas('warn');
        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_an_admin_resets_two_factor_for_a_lost_phone(): void
    {
        $this->signIn();
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => 'ABC', 'two_factor_confirmed_at' => now()])->save();
        $this->post("/users/{$user->id}/reset-two-factor")->assertSessionHas('ok');
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_first_admin_from_the_command_line(): void
    {
        $this->assertSame(1, Artisan::call('cdn:user', ['email' => 'admin@example.com', '--password' => 'short']));
        $this->assertSame(0, Artisan::call('cdn:user', ['email' => 'Admin@example.com', '--password' => 'a long enough password']));
        $this->assertDatabaseHas('users', ['email' => 'admin@example.com', 'role' => 'admin']);
        // --if-no-users: the bootstrap on container start never touches existing accounts
        $this->assertSame(0, Artisan::call('cdn:user', ['email' => 'other@example.com', '--password' => 'a long enough password', '--if-no-users' => true]));
        $this->assertDatabaseMissing('users', ['email' => 'other@example.com']);
    }
}
