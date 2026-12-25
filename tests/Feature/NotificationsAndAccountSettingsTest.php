<?php

namespace Tests\Feature;

use App\Mail\VerifyPortalEmailChange;
use App\Models\User;
use App\Notifications\PortalAccountNotification;
use App\Services\Notifications\PortalNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class NotificationsAndAccountSettingsTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://billing.example/whmcs',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'notifications.email_enabled' => true,
        ]);

        $this->fakeWhmcsHttp();
        Mail::fake();
    }

    public function test_notification_history_preferences_and_unread_actions_are_account_scoped(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);
        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        app(PortalNotifier::class)->send($user, 'account.verified', 'Email address verified', 'Your email address has been verified.');

        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertSee('Email address verified')
            ->assertSee('1 unread notification');

        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'));

        $this->assertNotNull($user->notifications()->firstOrFail()->fresh()->read_at);

        $categories = ['account', 'hosting', 'domains', 'billing', 'payments', 'support', 'announcements', 'security'];
        $portal = array_fill_keys($categories, '1');
        $email = array_fill_keys($categories, '0');
        $portal['account'] = '0';
        $email['account'] = '1';

        $this->actingAs($user)
            ->put('/settings/notifications', ['portal' => $portal, 'email' => $email])
            ->assertRedirect(route('notifications.preferences'));

        $user->refresh();
        $this->assertFalse($user->notificationPreference('portal', 'account'));
        $this->assertTrue($user->notificationPreference('email', 'account'));
        $this->assertContains('mail', (new PortalAccountNotification('account.test:user:'.$user->id, 'Test', 'Test'))->via($user));

        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertSee('No notifications')
            ->assertDontSee('Email address verified');

        $this->assertSame(0, $user->notifications()->whereNull('read_at')->count());
        $this->assertSame(0, $otherUser->notifications()->count());
    }

    public function test_profile_preferences_contact_sync_and_verified_email_change(): void
    {
        $user = User::factory()->provisioned()->create([
            'whmcs_customer_id' => 1001,
            'firstname' => 'Alex',
            'lastname' => 'Morgan',
        ]);

        $this->actingAs($user)
            ->put('/settings/profile', [
                'name' => 'Alex M.',
                'timezone' => 'Asia/Kuala_Lumpur',
                'date_format' => 'd M Y',
                'time_format' => '24h',
            ])
            ->assertRedirect(route('account.profile'));

        $user->refresh();
        $this->assertSame('Alex M.', $user->name);
        $this->assertSame('22 Dec 2026 20:30', $user->formatDateTime(CarbonImmutable::parse('2026-12-22 12:30:00', 'UTC')));

        $this->actingAs($user)
            ->put('/settings/contact', [
                'firstname' => 'Alexandra',
                'lastname' => 'Morgan',
                'companyname' => 'Morgan Studio',
                'address1' => '12 Demo Street',
                'address2' => '',
                'city' => 'Austin',
                'state' => 'Texas',
                'postcode' => '78701',
                'country' => 'us',
                'phonenumber' => '+1.5125550100',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('account.profile'));

        $user->refresh();
        $this->assertSame('Alexandra', $user->firstname);
        $this->assertSame('US', $user->country);

        $this->actingAs($user)
            ->post('/settings/email', [
                'new_email' => 'alexandra@example.test',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('account.profile'));

        $user->refresh();
        $this->assertSame('alexandra@example.test', $user->pending_email);

        $verificationUrl = null;
        Mail::assertSent(VerifyPortalEmailChange::class, function (VerifyPortalEmailChange $mail) use (&$verificationUrl): bool {
            $verificationUrl = $mail->verificationUrl;

            return true;
        });

        $this->assertIsString($verificationUrl);
        $this->get($verificationUrl)
            ->assertRedirect(route('account.profile'));

        $user->refresh();
        $this->assertSame('alexandra@example.test', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
    }
}
