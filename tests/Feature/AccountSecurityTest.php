<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_renders(): void
    {
        $user = User::factory()->provisioned()->create();

        $this->withoutVite()
            ->actingAs($user)
            ->get('/settings/security')
            ->assertOk()
            ->assertSee('Security settings');
    }

    public function test_password_can_be_updated_with_current_password(): void
    {
        $user = User::factory()->provisioned()->create(['password' => 'password']);

        $this->actingAs($user)
            ->put('/settings/password', [
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect(route('account.security'));

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_current_password_is_required_for_password_accounts(): void
    {
        $user = User::factory()->provisioned()->create(['password' => 'password']);

        $this->actingAs($user)
            ->put('/settings/password', [
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_google_only_account_can_set_a_password_without_current_password(): void
    {
        $user = User::factory()->provisioned()->create(['password' => null]);

        $this->actingAs($user)
            ->put('/settings/password', [
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect(route('account.security'));

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_other_sessions_can_be_revoked(): void
    {
        $user = User::factory()->provisioned()->create();

        $this->actingAs($user)->get('/settings/security');

        $otherSession = UserSession::create([
            'user_id' => $user->id,
            'session_hash' => UserSession::hashSessionId('other-session'),
            'ip_address' => '192.0.2.1',
            'user_agent' => 'Other browser',
            'last_activity_at' => now(),
        ]);

        $this->delete('/settings/sessions/others')
            ->assertRedirect(route('account.security'));

        $this->assertNotNull($otherSession->fresh()->revoked_at);
    }

    public function test_specific_other_session_can_be_revoked(): void
    {
        $user = User::factory()->provisioned()->create();

        $otherSession = UserSession::create([
            'user_id' => $user->id,
            'session_hash' => UserSession::hashSessionId('specific-session'),
            'ip_address' => '192.0.2.2',
            'user_agent' => 'Other browser',
            'last_activity_at' => now(),
        ]);

        $this->actingAs($user)
            ->delete(route('account.sessions.destroy', $otherSession))
            ->assertRedirect(route('account.security'));

        $this->assertNotNull($otherSession->fresh()->revoked_at);
    }
}
