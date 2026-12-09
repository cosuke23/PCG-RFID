<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/personnel')->assertRedirect('/login');
    }

    public function test_login_works_and_is_audited(): void
    {
        $user = User::factory()->create(['email' => 'officer@pcg.local']);

        $this->post('/login', ['email' => 'officer@pcg.local', 'password' => 'password'])
            ->assertRedirect('/personnel');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $user->id]);
    }

    public function test_disabled_account_cannot_log_in(): void
    {
        User::factory()->create(['email' => 'old@pcg.local', 'is_active' => false]);

        $this->post('/login', ['email' => 'old@pcg.local', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'login_failed']);
    }

    public function test_disabled_while_logged_in_is_kicked_out(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)->get('/personnel')->assertRedirect('/login');
    }

    public function test_only_admin_reaches_users_and_audit(): void
    {
        foreach (['id_officer', 'verifier', 'viewer'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->actingAs($user)->get('/audit')->assertForbidden();
        }

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/users')->assertOk();
        $this->actingAs($admin)->get('/audit')->assertOk();
    }

    public function test_admin_creates_user_and_password_is_not_logged(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/users', [
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@pcg.local',
            'role' => 'id_officer',
            'is_active' => '1',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ])->assertRedirect('/users');

        $created = User::where('email', 'juan@pcg.local')->firstOrFail();
        $this->assertSame('id_officer', $created->role);

        $log = AuditLog::where('action', 'created')->where('subject_id', $created->id)->firstOrFail();
        $this->assertArrayNotHasKey('password', $log->changes);
    }

    public function test_admin_cannot_demote_or_disable_self(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put("/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'viewer',
        ])->assertRedirect('/users');

        $admin->refresh();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->is_active);
    }
}
