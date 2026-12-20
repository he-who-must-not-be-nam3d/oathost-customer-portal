<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_start_two_factor_setup(): void
    {
        $user = User::factory()->provisioned()->create();

        $this->actingAs($user)
            ->post('/settings/two-factor/enable')
            ->assertRedirect(route('account.security'));

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertStringStartsWith(
            'data:image/svg+xml;base64,',
            app(TwoFactorService::class)->qrCodeDataUri($user, $user->two_factor_secret),
        );
    }

    public function test_valid_code_confirms_two_factor_and_returns_recovery_codes(): void
    {
        $user = User::factory()->provisioned()->create();
        $this->actingAs($user)->post('/settings/two-factor/enable');

        $code = app(Google2FA::class)->getCurrentOtp($user->fresh()->two_factor_secret);

        $this->post('/settings/two-factor/confirm', ['code' => $code])
            ->assertRedirect(route('account.security'))
            ->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === 8);

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertSame(8, app(TwoFactorService::class)->recoveryCodesRemaining($user));
    }

    public function test_invalid_confirmation_code_is_rejected(): void
    {
        $user = User::factory()->provisioned()->create();
        $this->actingAs($user)->post('/settings/two-factor/enable');

        $this->post('/settings/two-factor/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_login_requires_two_factor_challenge(): void
    {
        $user = $this->userWithTwoFactor();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        $code = app(Google2FA::class)->getCurrentOtp($user->two_factor_secret);

        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_code_can_be_used_once(): void
    {
        $user = User::factory()->provisioned()->create();
        $this->actingAs($user)->post('/settings/two-factor/enable');
        $code = app(Google2FA::class)->getCurrentOtp($user->fresh()->two_factor_secret);

        $this->post('/settings/two-factor/confirm', ['code' => $code])
            ->assertSessionHas('recovery_codes');

        $recoveryCode = session('recovery_codes')[0];

        $this->post('/logout');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCode])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(7, app(TwoFactorService::class)->recoveryCodesRemaining($user->fresh()));
    }

    public function test_two_factor_can_be_disabled_with_password(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)
            ->delete('/settings/two-factor', ['current_password' => 'password'])
            ->assertRedirect(route('account.security'));

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_google_only_account_can_disable_two_factor_without_password(): void
    {
        $user = User::factory()->provisioned()->create(['password' => null]);
        $this->actingAs($user)->post('/settings/two-factor/enable');
        $code = app(Google2FA::class)->getCurrentOtp($user->fresh()->two_factor_secret);
        $this->post('/settings/two-factor/confirm', ['code' => $code]);

        $this->delete('/settings/two-factor')
            ->assertRedirect(route('account.security'));

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_recovery_codes_can_be_regenerated(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)
            ->post('/settings/two-factor/recovery-codes', ['current_password' => 'password'])
            ->assertRedirect(route('account.security'))
            ->assertSessionHas('recovery_codes', fn (array $codes) => count($codes) === 8);

        $this->assertSame(8, app(TwoFactorService::class)->recoveryCodesRemaining($user));
    }

    private function userWithTwoFactor(): User
    {
        $user = User::factory()->provisioned()->create();
        $secret = app(TwoFactorService::class)->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => app(TwoFactorService::class)->hashRecoveryCodes(['AAAAA-BBBBB']),
        ])->save();

        return $user;
    }
}
