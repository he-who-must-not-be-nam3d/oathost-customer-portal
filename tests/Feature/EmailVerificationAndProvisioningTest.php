<?php

namespace Tests\Feature;

use App\Enums\ProvisioningStatus;
use App\Integrations\WHMCS\CustomerProvisioner;
use App\Jobs\ProvisionWhmcsCustomer;
use App\Models\User;
use App\Services\Account\ProvisioningManager;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class EmailVerificationAndProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_user_with_details_is_queued_for_provisioning(): void
    {
        Queue::fake();

        $user = User::factory()->unverified()->withAccountDetails()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)
            ->get($url)
            ->assertRedirect(route('account.setup'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertSame(ProvisioningStatus::Queued, $user->fresh()->whmcs_provisioning_status);
        Queue::assertPushed(ProvisionWhmcsCustomer::class, fn (ProvisionWhmcsCustomer $job) => $job->userId === $user->id);

        $notifications = $user->fresh()->notifications;
        $this->assertCount(1, $notifications);
        $this->assertSame('account.verified:user:'.$user->id, $notifications->first()->data['event']);
    }

    public function test_verification_without_details_does_not_queue_provisioning(): void
    {
        Queue::fake();

        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)
            ->get($url)
            ->assertRedirect(route('account.details.edit'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertSame(ProvisioningStatus::PendingDetails, $user->fresh()->whmcs_provisioning_status);
        Queue::assertNotPushed(ProvisionWhmcsCustomer::class);
    }

    public function test_verification_link_with_wrong_hash_is_forbidden(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => 'wrong-hash',
        ]);

        $this->actingAs($user)->get($url)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_email_can_be_resent(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post('/email/verification-notification')
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_verified_user_requesting_verification_is_redirected_to_dashboard(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/email/verification-notification')
            ->assertRedirect(route('account.details.edit'));

        Notification::assertNothingSent();
    }

    public function test_job_marks_customer_as_provisioned(): void
    {
        $user = User::factory()->withAccountDetails()->create();

        $provisioner = Mockery::mock(CustomerProvisioner::class);
        $provisioner->shouldReceive('provision')->once()->withArgs(
            fn (User $argument) => $argument->is($user)
        )->andReturn(42);

        (new ProvisionWhmcsCustomer($user->id))->handle($provisioner);

        $user->refresh();
        $this->assertSame(42, $user->whmcs_customer_id);
        $this->assertSame(ProvisioningStatus::Provisioned, $user->whmcs_provisioning_status);
        $this->assertNotNull($user->whmcs_provisioned_at);

        $notifications = $user->notifications;
        $this->assertCount(1, $notifications);
        $this->assertSame('account.provisioned:user:'.$user->id, $notifications->first()->data['event']);
    }

    public function test_job_marks_provisioning_failed_on_error(): void
    {
        $user = User::factory()->withAccountDetails()->create();

        $provisioner = Mockery::mock(CustomerProvisioner::class);
        $provisioner->shouldReceive('provision')->once()->andThrow(new RuntimeException('WHMCS unavailable'));

        $this->expectException(RuntimeException::class);

        try {
            (new ProvisionWhmcsCustomer($user->id))->handle($provisioner);
        } finally {
            $this->assertSame(ProvisioningStatus::Failed, $user->fresh()->whmcs_provisioning_status);
            $notifications = $user->notifications;
            $this->assertCount(1, $notifications);
            $this->assertSame('account.provisioning_failed:user:'.$user->id, $notifications->first()->data['event']);
        }
    }

    public function test_portal_notifications_are_idempotent_per_user_and_event(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $notifier = app(PortalNotifier::class);

        $notifier->send($user, 'account.verified', 'Email address verified', 'Verified.');
        $notifier->send($user, 'account.verified', 'Email address verified', 'Verified.');
        $notifier->send($user, 'account.provisioned', 'Account setup complete', 'Ready.');
        $notifier->send($otherUser, 'account.verified', 'Email address verified', 'Verified.');

        $this->assertSame(2, $user->notifications()->count());
        $this->assertSame(1, $otherUser->notifications()->count());
    }

    public function test_failed_provisioning_retry_redirects_to_dashboard(): void
    {
        Queue::fake();

        $user = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Failed,
        ]);

        $this->actingAs($user)
            ->post(route('account.provisioning.retry'))
            ->assertRedirect(route('account.setup'))
            ->assertSessionMissing('status');

        $this->assertSame(ProvisioningStatus::Queued, $user->fresh()->whmcs_provisioning_status);
        Queue::assertPushed(ProvisionWhmcsCustomer::class, fn (ProvisionWhmcsCustomer $job) => $job->userId === $user->id);
    }

    public function test_retry_queues_failed_provisioning_only_when_ready(): void
    {
        Queue::fake();

        $ready = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Failed,
        ]);

        $manager = app(ProvisioningManager::class);
        $this->assertTrue($manager->retry($ready));
        $this->assertSame(ProvisioningStatus::Queued, $ready->fresh()->whmcs_provisioning_status);

        $alreadyProvisioned = User::factory()->withAccountDetails()->create([
            'whmcs_customer_id' => 123,
            'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
        ]);

        $this->assertFalse($manager->retry($alreadyProvisioned));
        Queue::assertPushed(ProvisionWhmcsCustomer::class, 1);
    }
}
