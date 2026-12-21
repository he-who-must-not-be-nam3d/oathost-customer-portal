<?php

namespace Tests\Feature;

use App\Integrations\WHMCS\CustomerProvisioner;
use App\Integrations\WHMCS\FakeWhmcsApi;
use App\Integrations\WHMCS\WhmcsApiContract;
use App\Integrations\WHMCS\WhmcsApiException;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Models\User;
use App\Services\Dashboard\DashboardDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class WhmcsFakeDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
    }

    public function test_fake_driver_is_selected_by_config_and_serves_realistic_dashboard_data(): void
    {
        $this->useFakeWhmcs('active');

        config([
            'whmcs.url' => '',
            'whmcs.api_identifier' => '',
            'whmcs.api_secret' => '',
        ]);

        $this->assertInstanceOf(FakeWhmcsApi::class, app(WhmcsApiContract::class));

        $reader = app(WhmcsDashboardReader::class);

        $customer = $reader->customerSummary(1001);
        $this->assertSame(1001, $customer->id);
        $this->assertSame('Alex Morgan', $customer->name);
        $this->assertSame('demo@oathost.test', $customer->email);
        $this->assertSame('Active', $customer->status);

        $services = $reader->hostingServices(1001);
        $this->assertCount(3, $services);
        $this->assertSame('Business Hosting', $services[0]->productName);
        $this->assertTrue($services[0]->isActive());

        $domains = $reader->domains(1001);
        $this->assertCount(3, $domains);
        $this->assertSame('demo-store.example', $domains[0]->domainName);

        $overdue = $reader->invoices(1001, 10, 'Overdue');
        $this->assertCount(1, $overdue);
        $this->assertSame(4001, $overdue[0]->id);
        $this->assertSame('INV-2026-1041', $overdue[0]->number);

        $unpaid = $reader->invoices(1001, 10, 'Unpaid');
        $this->assertCount(1, $unpaid);
        $this->assertSame(4002, $unpaid[0]->id);

        $this->assertSame([], $reader->invoices(1001, 10, 'Payment Pending'));

        $payments = $reader->recentPayments(1001);
        $this->assertCount(2, $payments);
        $this->assertSame(5002, $payments[0]->id);
        $this->assertSame('79.00', $payments[0]->amount);

        $tickets = $reader->openTickets(1001);
        $this->assertCount(1, $tickets);
        $this->assertSame('TKT-1042', $tickets[0]->ticketNumber);
        $this->assertSame('Open', $tickets[0]->status);

        $announcements = $reader->announcements();
        $this->assertCount(2, $announcements);
        $this->assertSame('Planned maintenance window', $announcements[0]->title);

        Http::assertNothingSent();
    }

    public function test_fake_driver_provides_invoice_line_items_and_ticket_replies(): void
    {
        $this->useFakeWhmcs('active');

        $api = app(WhmcsApiContract::class);

        $invoice = $api->callOrFail('GetInvoice', ['invoiceid' => 4001]);
        $this->assertSame('Overdue', $invoice['status']);
        $this->assertSame('19.95', $invoice['total']);
        $this->assertCount(1, $invoice['items']);
        $this->assertSame('Business Hosting - Monthly', $invoice['items'][0]['description']);

        $ticket = $api->callOrFail('GetTicket', ['ticketid' => 6001]);
        $this->assertSame('Open', $ticket['status']);
        $this->assertCount(2, $ticket['replies']);
        $this->assertTrue($ticket['replies'][1]['admin']);
        $this->assertStringContainsString('hosting node', $ticket['replies'][1]['message']);
    }

    public function test_fake_driver_supports_customer_provisioning_without_http_requests(): void
    {
        $this->useFakeWhmcs('active');

        $user = User::factory()->create();

        $this->assertSame(1001, app(CustomerProvisioner::class)->provision($user));
        $this->assertSame(1001, app(WhmcsApiContract::class)->addClient(['email' => $user->email]));

        Http::assertNothingSent();
    }

    public function test_fake_driver_empty_scenario_keeps_the_customer_and_returns_empty_sections(): void
    {
        $this->useFakeWhmcs('empty');

        $reader = app(WhmcsDashboardReader::class);

        $this->assertSame('Alex Morgan', $reader->customerSummary(1001)->name);
        $this->assertSame([], $reader->hostingServices(1001));
        $this->assertSame([], $reader->domains(1001));
        $this->assertSame([], $reader->invoices(1001));
        $this->assertSame([], $reader->recentPayments(1001));
        $this->assertSame([], $reader->openTickets(1001));
        $this->assertSame([], $reader->announcements());
    }

    public function test_fake_driver_suspended_scenario_includes_a_suspended_service(): void
    {
        $this->useFakeWhmcs('suspended');

        $services = app(WhmcsDashboardReader::class)->hostingServices(1001);
        $staging = collect($services)->firstWhere('productName', 'Staging Hosting');

        $this->assertNotNull($staging);
        $this->assertSame('Suspended', $staging->status);
        $this->assertTrue($staging->isSuspended());
    }

    public function test_fake_driver_billing_scenario_exposes_overdue_unpaid_and_pending_invoices(): void
    {
        $this->useFakeWhmcs('billing');

        $reader = app(WhmcsDashboardReader::class);

        $this->assertCount(1, $reader->invoices(1001, 10, 'Overdue'));
        $this->assertCount(1, $reader->invoices(1001, 10, 'Unpaid'));
        $this->assertCount(1, $reader->invoices(1001, 10, 'Payment Pending'));
        $this->assertCount(2, $reader->recentPayments(1001));
    }

    public function test_fake_driver_renewals_scenario_puts_domains_within_thirty_days(): void
    {
        $this->useFakeWhmcs('renewals');

        $domains = app(WhmcsDashboardReader::class)->domains(1001);

        $this->assertCount(3, $domains);

        foreach ($domains as $domain) {
            $this->assertNotNull($domain->nextDueDate);
            $this->assertTrue($domain->nextDueDate->between(now()->startOfDay(), now()->addDays(30)->endOfDay()));
        }

        $this->assertSame(now()->addDays(2)->toDateString(), $domains[0]->nextDueDate?->toDateString());
    }

    public function test_fake_driver_tickets_scenario_includes_open_and_answered_tickets(): void
    {
        $this->useFakeWhmcs('tickets');

        $tickets = app(WhmcsDashboardReader::class)->openTickets(1001);
        $statuses = array_map(static fn ($ticket): string => $ticket->status, $tickets);

        $this->assertCount(2, $tickets);
        $this->assertContains('Open', $statuses);
        $this->assertContains('Answered', $statuses);
        $this->assertNotContains('Closed', $statuses);
    }

    public function test_fake_driver_error_scenario_throws_a_whmcs_api_exception(): void
    {
        $this->useFakeWhmcs('error');

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('WHMCS GetClientsDetails failed: The demo WHMCS API returned an error.');

        app(WhmcsDashboardReader::class)->customerSummary(1001);
    }

    public function test_fake_driver_unavailable_scenario_throws_a_connection_failure_exception(): void
    {
        $this->useFakeWhmcs('unavailable');

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('WHMCS GetClientsDetails could not be reached.');

        app(WhmcsDashboardReader::class)->customerSummary(1001);
    }

    public function test_unknown_fake_scenario_is_rejected(): void
    {
        $this->useFakeWhmcs('missing-scenario');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported WHMCS demo scenario [missing-scenario]');

        app(WhmcsDashboardReader::class)->customerSummary(1001);
    }

    public function test_unknown_whmcs_driver_is_rejected(): void
    {
        config(['whmcs.driver' => 'bogus']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported WHMCS driver [bogus]');

        app(WhmcsApiContract::class);
    }

    public function test_fake_whmcs_driver_is_refused_in_production(): void
    {
        config(['whmcs.driver' => 'fake']);
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The fake WHMCS driver cannot be used in production.');

        app(WhmcsApiContract::class);
    }

    public function test_dashboard_renders_fake_active_scenario(): void
    {
        $this->dashboardFor('active')
            ->assertOk()
            ->assertSee('Alex Morgan')
            ->assertSee('Business Hosting')
            ->assertSee('demo-store.example')
            ->assertSee('INV-2026-1041')
            ->assertSee('INV-2026-1048')
            ->assertSee('TKT-1042')
            ->assertSee('Planned maintenance window')
            ->assertDontSee('Draft internal announcement')
            ->assertDontSee('TKT-1019')
            ->assertDontSee('wire:poll', false);
    }

    public function test_dashboard_renders_empty_scenario_states(): void
    {
        $this->dashboardFor('empty')
            ->assertOk()
            ->assertSee('Alex Morgan')
            ->assertSee('No hosting services yet')
            ->assertSee('No domains yet')
            ->assertSee('No outstanding invoices')
            ->assertSee('No recent payments')
            ->assertSee('No open support tickets')
            ->assertSee('No announcements')
            ->assertDontSee('Business Hosting');
    }

    public function test_dashboard_renders_suspended_scenario(): void
    {
        $this->dashboardFor('suspended')
            ->assertOk()
            ->assertSee('Suspended services')
            ->assertSee('Staging Hosting')
            ->assertSee('staging.example')
            ->assertSee('Suspended');
    }

    public function test_dashboard_renders_billing_scenario(): void
    {
        $this->dashboardFor('billing')
            ->assertOk()
            ->assertSee('INV-2026-1041')
            ->assertSee('INV-2026-1048')
            ->assertSee('INV-2026-1052')
            ->assertSee('Payment Pending')
            ->assertSee('USD 19.95');
    }

    public function test_dashboard_renders_renewals_scenario(): void
    {
        $this->dashboardFor('renewals')
            ->assertOk()
            ->assertSee('Upcoming renewals')
            ->assertSee('demo-store.example')
            ->assertSee('portfolio.example')
            ->assertSee('staging.example');
    }

    public function test_dashboard_renders_tickets_scenario(): void
    {
        $this->dashboardFor('tickets')
            ->assertOk()
            ->assertSee('Cannot access hosting control panel')
            ->assertSee('Question about invoice upgrade')
            ->assertSee('Answered')
            ->assertDontSee('SSL certificate installed');
    }

    public function test_dashboard_renders_error_when_fake_whmcs_is_unavailable(): void
    {
        $this->useFakeWhmcs('error');
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);
        app(DashboardDataService::class)->refresh($user);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(DashboardDataService::ERROR_MESSAGE)
            ->assertSee('Try again')
            ->assertDontSee('Alex Morgan');
    }

    private function useFakeWhmcs(string $scenario = 'active'): void
    {
        config([
            'whmcs.driver' => 'fake',
            'whmcs.demo_scenario' => $scenario,
        ]);

        Cache::flush();
    }

    private function dashboardFor(string $scenario): TestResponse
    {
        $this->useFakeWhmcs($scenario);
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);
        app(DashboardDataService::class)->refresh($user);

        return $this->actingAs($user)->get('/dashboard');
    }
}
