<?php

namespace Tests\Feature;

use App\Jobs\RefreshDashboardSnapshot;
use App\Livewire\Dashboard\DashboardOverview;
use App\Models\User;
use App\Services\Dashboard\DashboardDataService;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://whmcs.example',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.timeout' => 5,
            'dashboard.fresh_seconds' => 300,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('verification.notice'));
    }

    public function test_unprovisioned_user_without_details_is_redirected_to_account_details(): void
    {
        Http::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('account.details.edit'));

        Http::assertNothingSent();
    }

    public function test_provisioned_user_sees_loading_state_and_polls_for_data(): void
    {
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Loading')
            ->assertSee('wire:poll.3s', false);

        Queue::assertPushed(RefreshDashboardSnapshot::class, fn (RefreshDashboardSnapshot $job): bool => $job->userId === $user->id
            && $job->customerId === 42);
    }

    public function test_dashboard_renders_cached_sections_notifications_and_sanitized_announcements(): void
    {
        $this->fakeWhmcs();
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 77]);
        $notifications = app(PortalNotifier::class);
        $notifications->send($user, 'account.verified', 'Email address verified', 'Your email address has been verified.');
        $notifications->send($user, 'account.provisioned', 'Account setup complete', 'Your customer account is ready.');
        $notifications->send($otherUser, 'account.verified', 'Other customer event', 'This belongs to another customer.');
        app(DashboardDataService::class)->refresh($user);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk()
            ->assertSee('Customer 42')
            ->assertSee('Product 42')
            ->assertSee('customer42.example')
            ->assertSee('INV-300')
            ->assertSee(route('billing.invoices.show', 300), false)
            ->assertDontSee('viewinvoice.php', false)
            ->assertSee('USD 9.95')
            ->assertSee('Invoice Payment')
            ->assertSee('Support request')
            ->assertSee('Safe update')
            ->assertSee('Email address verified')
            ->assertSee('Account setup complete')
            ->assertDontSee('Other customer event')
            ->assertDontSee('alert(', false)
            ->assertDontSee('wire:poll', false);
    }

    public function test_retry_refresh_clears_failed_snapshot_and_returns_to_loading(): void
    {
        Http::fake(['*' => Http::response(['result' => 'error', 'message' => 'Unavailable'])]);
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        app(DashboardDataService::class)->refresh($user);
        $this->actingAs($user);

        Livewire::test(DashboardOverview::class)
            ->assertSee('Try again')
            ->call('retryRefresh')
            ->assertSee('Loading')
            ->assertSee('wire:poll.3s', false);

        Queue::assertPushed(RefreshDashboardSnapshot::class, fn (RefreshDashboardSnapshot $job): bool => $job->userId === $user->id
            && $job->customerId === 42);
    }

    private function fakeWhmcs(): void
    {
        Http::fake(function ($request) {
            $data = $request->data();
            $clientId = (int) ($data['clientid'] ?? $data['userid'] ?? 0);

            return match ($data['action'] ?? null) {
                'GetClientsDetails' => Http::response([
                    'result' => 'success',
                    'client' => [
                        'id' => $clientId,
                        'fullname' => 'Customer '.$clientId,
                        'email' => 'customer'.$clientId.'@example.com',
                        'status' => 'Active',
                        'currency_code' => 'USD',
                    ],
                ]),
                'GetClientsProducts' => Http::response(['result' => 'success', 'products' => ['product' => [[
                    'id' => 100 + $clientId,
                    'name' => 'Product '.$clientId,
                    'domain' => 'customer'.$clientId.'.example',
                    'status' => 'Active',
                    'billingcycle' => 'Monthly',
                    'nextduedate' => '2027-01-01',
                    'recurringamount' => '9.95',
                ]]]]),
                'GetClientsDomains' => Http::response(['result' => 'success', 'domains' => ['domain' => [[
                    'id' => 200 + $clientId,
                    'domainname' => 'customer'.$clientId.'.example',
                    'status' => 'Active',
                    'registrar' => 'Example',
                    'expirydate' => '2027-02-01',
                    'nextduedate' => '2027-01-01',
                    'recurringamount' => '12.00',
                ]]]]),
                'GetInvoices' => Http::response(
                    ($data['status'] ?? null) === 'Unpaid'
                        ? ['result' => 'success', 'invoices' => ['invoice' => [[
                            'id' => 300 + $clientId,
                            'invoicenum' => 'INV-300',
                            'date' => '2026-12-01',
                            'duedate' => '2026-12-08',
                            'total' => '9.95',
                            'status' => 'Unpaid',
                            'currencycode' => 'USD',
                        ]]]]
                        : ['result' => 'success', 'invoices' => []],
                ),
                'GetTransactions' => Http::response(['result' => 'success', 'transactions' => ['transaction' => [[
                    'id' => (string) (400 + $clientId),
                    'invoiceid' => '300',
                    'gateway' => 'stripe',
                    'date' => '2026-12-02 10:00:00',
                    'description' => 'Invoice Payment',
                    'amountin' => '9.95',
                ]]]]),
                'GetTickets' => Http::response(['result' => 'success', 'tickets' => ['ticket' => [[
                    'id' => 500 + $clientId,
                    'tid' => 'TICKET-500',
                    'subject' => 'Support request',
                    'status' => 'Open',
                    'priority' => 'Medium',
                    'deptid' => '2',
                    'lastreply' => '2026-12-03 10:00:00',
                ]]]]),
                'GetAnnouncements' => Http::response([
                    'result' => 'success',
                    'announcements' => [[
                        'id' => 600,
                        'title' => 'Announcement',
                        'announcement' => '<p>Safe update</p><script>alert("xss")</script>',
                        'date' => '2026-12-01 10:00:00',
                        'published' => '1',
                    ]],
                ]),
                default => Http::response(['result' => 'error', 'message' => 'Unexpected action']),
            };
        });
    }
}
