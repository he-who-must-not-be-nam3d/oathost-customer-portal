<?php

namespace Tests\Feature;

use App\Enums\ProvisioningStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalSetupFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_unprovisioned_user_without_details_is_redirected_to_details_from_portal_pages(): void
    {
        $user = User::factory()->create();

        foreach ([
            '/dashboard',
            '/account',
            '/settings/profile',
            '/settings/security',
            '/services',
            '/domains',
            '/invoices',
            '/support/tickets',
            '/notifications',
        ] as $uri) {
            $this->actingAs($user)
                ->get($uri)
                ->assertRedirect(route('account.details.edit'));
        }
    }

    public function test_unprovisioned_user_with_details_is_redirected_to_global_loader_from_portal_pages(): void
    {
        $user = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Queued,
        ]);

        foreach ([
            '/dashboard',
            '/account',
            '/settings/profile',
            '/settings/security',
            '/services',
            '/domains',
            '/invoices',
            '/support/tickets',
            '/notifications',
        ] as $uri) {
            $this->actingAs($user)
                ->get($uri)
                ->assertRedirect(route('account.setup'));
        }
    }

    public function test_setup_page_renders_global_loader_with_bounded_timeout(): void
    {
        $user = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Queued,
        ]);

        $this->withoutVite()
            ->actingAs($user)
            ->get(route('account.setup'))
            ->assertOk()
            ->assertSee('Preparing your portal')
            ->assertSee('data-portal-setup-loader', false)
            ->assertSee('data-timeout-ms="90000"', false)
            ->assertSee('data-poll-interval-ms="3000"', false)
            ->assertSee('window.setTimeout', false)
            ->assertSee('this.visible = false', false)
            ->assertDontSee('Your account details have been saved.')
            ->assertDontSee('Account setup')
            ->assertDontSee('Your customer account setup status.')
            ->assertDontSee('We are setting up your account');
    }

    public function test_setup_status_endpoint_reports_queued_failed_and_provisioned_states(): void
    {
        $queued = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Queued,
        ]);

        $this->actingAs($queued)
            ->getJson(route('account.setup.status'))
            ->assertOk()
            ->assertJson([
                'provisioned' => false,
                'failed' => false,
            ]);

        $failed = User::factory()->withAccountDetails()->create([
            'whmcs_provisioning_status' => ProvisioningStatus::Failed,
        ]);

        $this->actingAs($failed)
            ->getJson(route('account.setup.status'))
            ->assertOk()
            ->assertJson([
                'provisioned' => false,
                'failed' => true,
            ]);

        $this->withoutVite()
            ->actingAs($failed)
            ->get(route('account.setup'))
            ->assertOk()
            ->assertSee('failed: true', false)
            ->assertSee('We could not finish preparing your portal.', false);

        $provisioned = User::factory()->provisioned()->create();

        $this->actingAs($provisioned)
            ->getJson(route('account.setup.status'))
            ->assertOk()
            ->assertJson([
                'provisioned' => true,
                'failed' => false,
            ]);
    }

    public function test_provisioned_user_is_sent_from_setup_loader_to_dashboard(): void
    {
        $user = User::factory()->provisioned()->create();

        $this->actingAs($user)
            ->get(route('account.setup'))
            ->assertRedirect(route('dashboard'));

        $this->withoutVite()
            ->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-portal-setup-loader', false)
            ->assertDontSee('Account setup')
            ->assertDontSee('We are setting up your account');
    }
}
