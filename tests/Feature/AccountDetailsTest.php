<?php

namespace Tests\Feature;

use App\Enums\ProvisioningStatus;
use App\Jobs\ProvisionWhmcsCustomer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AccountDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_save_details_and_trigger_provisioning(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/account/details', [
                'companyname' => 'Example Ltd',
                'address1' => '1 Example Street',
                'address2' => 'Suite 2',
                'city' => 'Example City',
                'state' => 'Example State',
                'postcode' => '12345',
                'country' => 'us',
                'phonenumber' => '+1 555 0100',
            ])
            ->assertRedirect(route('account.setup'))
            ->assertSessionMissing('status');

        $user->refresh();
        $this->assertSame('Example Ltd', $user->companyname);
        $this->assertSame('US', $user->country);
        $this->assertSame(ProvisioningStatus::Queued, $user->whmcs_provisioning_status);
        Queue::assertPushed(ProvisionWhmcsCustomer::class, fn (ProvisionWhmcsCustomer $job) => $job->userId === $user->id);

        $this->withoutVite()
            ->get(route('account.setup'))
            ->assertOk()
            ->assertSee('Preparing your portal')
            ->assertSee('data-portal-setup-loader', false)
            ->assertDontSee('Your account details have been saved.')
            ->assertDontSee('Account setup')
            ->assertDontSee('Your customer account setup status.')
            ->assertDontSee('We are setting up your account');
    }

    public function test_details_form_renders(): void
    {
        $user = User::factory()->create();

        $this->withoutVite()
            ->actingAs($user)
            ->get('/account/details')
            ->assertOk()
            ->assertSee('Account details');
    }

    public function test_details_cannot_be_changed_after_provisioning(): void
    {
        $user = User::factory()->withAccountDetails()->create([
            'whmcs_customer_id' => 123,
            'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
        ]);

        $this->actingAs($user)
            ->get('/account/details')
            ->assertRedirect(route('account.show'));

        $this->actingAs($user)
            ->put('/account/details', [
                'address1' => 'Changed',
                'city' => 'Changed',
                'state' => 'Changed',
                'postcode' => '99999',
                'country' => 'CA',
                'phonenumber' => '+1 555 0101',
            ])
            ->assertRedirect(route('account.show'));

        $this->assertNotSame('Changed', $user->fresh()->address1);
    }

    public function test_account_page_renders_without_setup_status_copy_for_provisioned_users(): void
    {
        $user = User::factory()->provisioned()->create();

        $this->withoutVite()
            ->actingAs($user)
            ->get('/account')
            ->assertOk()
            ->assertDontSee('Account setup')
            ->assertDontSee('Your customer account setup status.')
            ->assertDontSee('We are setting up your account')
            ->assertDontSee('data-portal-setup-loader', false);
    }

    public function test_unprovisioned_user_with_saved_details_is_sent_to_global_loader(): void
    {
        $user = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Queued,
        ]);

        $this->actingAs($user)
            ->get('/account')
            ->assertRedirect(route('account.setup'));

        $this->actingAs($user)
            ->get('/account/details')
            ->assertRedirect(route('account.setup'));

        $this->withoutVite()
            ->actingAs($user)
            ->get(route('account.setup'))
            ->assertOk()
            ->assertSee('data-portal-setup-loader', false)
            ->assertSee('data-timeout-ms="90000"', false)
            ->assertSee('data-poll-interval-ms="3000"', false)
            ->assertSee('window.setTimeout', false);
    }
}
