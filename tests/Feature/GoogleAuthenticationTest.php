<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_callback_creates_verified_account_and_logs_in(): void
    {
        $this->fakeGoogleUser([
            'id' => 'google-1',
            'name' => 'Alice Example',
            'email' => 'alice@example.com',
            'email_verified' => true,
        ]);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('account.details.edit'));

        $user = User::where('email', 'alice@example.com')->first();

        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-1', $user->google_id);
        $this->assertNull($user->password);
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_google_email_must_be_verified(): void
    {
        $this->fakeGoogleUser([
            'id' => 'google-1',
            'name' => 'Alice Example',
            'email' => 'alice@example.com',
            'email_verified' => false,
        ]);

        $this->get('/auth/google/callback')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'alice@example.com']);
    }

    public function test_google_login_links_an_existing_email_account(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com', 'google_id' => null]);

        $this->fakeGoogleUser([
            'id' => 'google-1',
            'name' => 'Alice Example',
            'email' => 'alice@example.com',
            'email_verified' => true,
        ]);

        $this->get('/auth/google/callback')->assertRedirect(route('account.details.edit'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-1', $user->fresh()->google_id);
    }

    public function test_google_login_rejects_a_different_linked_account(): void
    {
        User::factory()->create([
            'email' => 'alice@example.com',
            'google_id' => 'different-google-id',
        ]);

        $this->fakeGoogleUser([
            'id' => 'google-1',
            'name' => 'Alice Example',
            'email' => 'alice@example.com',
            'email_verified' => true,
        ]);

        $this->get('/auth/google/callback')->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    private function fakeGoogleUser(array $attributes): void
    {
        $provider = Mockery::mock(AbstractProvider::class);
        $provider->shouldReceive('user')->once()->andReturn(SocialiteUser::fake($attributes));

        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
    }
}
