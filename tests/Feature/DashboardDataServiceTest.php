<?php

namespace Tests\Feature;

use App\Enums\SectionStatus;
use App\Jobs\RefreshDashboardSnapshot;
use App\Models\User;
use App\Services\Dashboard\DashboardDataService;
use App\Services\Dashboard\DashboardSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class DashboardDataServiceTest extends TestCase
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

    public function test_first_request_returns_loading_snapshot_and_queues_refresh(): void
    {
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);

        $snapshot = app(DashboardDataService::class)->forUser($user);

        foreach (DashboardSnapshot::SECTION_KEYS as $key) {
            $this->assertSame(SectionStatus::Loading, $snapshot->section($key)->status);
        }

        Queue::assertPushed(RefreshDashboardSnapshot::class, fn (RefreshDashboardSnapshot $job): bool => $job->userId === $user->id
            && $job->customerId === 42);
        Http::assertNothingSent();
    }

    public function test_refresh_populates_cache_and_isolates_customers_by_user_and_customer_id(): void
    {
        $fail = false;
        $this->fakeWhmcs($fail);
        Queue::fake();

        $firstUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $secondUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 77]);
        $service = app(DashboardDataService::class);

        $first = $service->refresh($firstUser);
        $second = $service->refresh($secondUser);

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame(SectionStatus::Ready, $first->section(DashboardSnapshot::CUSTOMER)->status);
        $this->assertSame('Customer 42', $first->section(DashboardSnapshot::CUSTOMER)->data['name']);
        $this->assertSame(SectionStatus::Ready, $first->section(DashboardSnapshot::HOSTING)->status);
        $this->assertSame('Product 42', $first->section(DashboardSnapshot::HOSTING)->data[0]['product_name']);
        $this->assertCount(1, $first->section(DashboardSnapshot::INVOICES)->data);
        $this->assertSame(SectionStatus::Ready, $first->section(DashboardSnapshot::PAYMENTS)->status);
        $this->assertSame(SectionStatus::Ready, $first->section(DashboardSnapshot::TICKETS)->status);

        $this->assertSame('Customer 77', $second->section(DashboardSnapshot::CUSTOMER)->data['name']);
        $this->assertSame(SectionStatus::Empty, $second->section(DashboardSnapshot::HOSTING)->status);
        $this->assertSame([], $second->section(DashboardSnapshot::HOSTING)->data);
        $this->assertSame(SectionStatus::Empty, $second->section(DashboardSnapshot::DOMAINS)->status);
        $this->assertSame(SectionStatus::Empty, $second->section(DashboardSnapshot::INVOICES)->status);
        $this->assertSame(SectionStatus::Empty, $second->section(DashboardSnapshot::PAYMENTS)->status);
        $this->assertSame(SectionStatus::Empty, $second->section(DashboardSnapshot::TICKETS)->status);

        $cachedFirst = $service->forUser($firstUser);
        $cachedSecond = $service->forUser($secondUser);

        $this->assertSame('Customer 42', $cachedFirst->section(DashboardSnapshot::CUSTOMER)->data['name']);
        $this->assertSame('Customer 77', $cachedSecond->section(DashboardSnapshot::CUSTOMER)->data['name']);
        $this->assertSame(SectionStatus::Ready, $cachedFirst->section(DashboardSnapshot::CUSTOMER)->status);
        Queue::assertNotPushed(RefreshDashboardSnapshot::class);
    }

    public function test_stale_snapshot_is_returned_while_refresh_is_queued(): void
    {
        $fail = false;
        $this->fakeWhmcs($fail);
        Queue::fake();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $service = app(DashboardDataService::class);
        $service->refresh($user);

        $this->travel(301)->seconds();

        $snapshot = $service->forUser($user);

        $this->assertSame(SectionStatus::Stale, $snapshot->section(DashboardSnapshot::CUSTOMER)->status);
        $this->assertSame(SectionStatus::Stale, $snapshot->section(DashboardSnapshot::HOSTING)->status);
        $this->assertSame('Customer 42', $snapshot->section(DashboardSnapshot::CUSTOMER)->data['name']);
        Queue::assertPushed(RefreshDashboardSnapshot::class);
    }

    public function test_failed_refresh_keeps_cached_data_as_stale_with_updated_metadata(): void
    {
        $fail = false;
        $this->fakeWhmcs($fail);

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $service = app(DashboardDataService::class);
        $initial = $service->refresh($user);
        $initialUpdatedAt = $initial->section(DashboardSnapshot::CUSTOMER)->updatedAt;

        $this->travel(20)->seconds();
        $fail = true;

        $refreshed = $service->refresh($user);

        $this->assertNotNull($refreshed);
        $customer = $refreshed->section(DashboardSnapshot::CUSTOMER);
        $this->assertSame(SectionStatus::Stale, $customer->status);
        $this->assertSame('Customer 42', $customer->data['name']);
        $this->assertSame(DashboardDataService::ERROR_MESSAGE, $customer->error);
        $this->assertSame($initialUpdatedAt->getTimestamp(), $customer->updatedAt->getTimestamp());
        $this->assertSame(now()->getTimestamp(), $refreshed->checkedAt->getTimestamp());

        $hosting = $refreshed->section(DashboardSnapshot::HOSTING);
        $this->assertSame(SectionStatus::Stale, $hosting->status);
        $this->assertSame('Product 42', $hosting->data[0]['product_name']);
    }

    public function test_failed_refresh_without_cache_marks_sections_as_error(): void
    {
        $fail = false;
        $this->fakeWhmcs($fail);
        $fail = true;

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $snapshot = app(DashboardDataService::class)->refresh($user);

        $this->assertNotNull($snapshot);

        foreach (DashboardSnapshot::SECTION_KEYS as $key) {
            $section = $snapshot->section($key);
            $this->assertSame(SectionStatus::Error, $section->status);
            $this->assertSame(DashboardDataService::ERROR_MESSAGE, $section->error);
        }

        $this->assertNull($snapshot->section(DashboardSnapshot::CUSTOMER)->data);
        $this->assertSame([], $snapshot->section(DashboardSnapshot::HOSTING)->data);
    }

    public function test_refresh_is_skipped_when_a_lock_is_held(): void
    {
        $fail = false;
        $this->fakeWhmcs($fail);

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $lock = Cache::lock('dashboard:refresh:user:'.$user->id.':customer:42', 120);

        $this->assertTrue($lock->get());

        try {
            $snapshot = app(DashboardDataService::class)->refresh($user);

            $this->assertNull($snapshot);
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_refresh_job_ignores_mismatched_customer_mapping_and_refreshes_matching_mapping(): void
    {
        $fail = false;
        $this->fakeWhmcs($fail);

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 42]);
        $service = app(DashboardDataService::class);

        (new RefreshDashboardSnapshot($user->id, 999))->handle($service);

        Http::assertNothingSent();

        (new RefreshDashboardSnapshot($user->id, 42))->handle($service);

        $snapshot = $service->forUser($user);

        $this->assertSame(SectionStatus::Ready, $snapshot->section(DashboardSnapshot::CUSTOMER)->status);
        $this->assertSame('Customer 42', $snapshot->section(DashboardSnapshot::CUSTOMER)->data['name']);
    }

    public function test_unprovisioned_user_cannot_resolve_dashboard_data(): void
    {
        $user = User::factory()->create();

        $this->expectException(RuntimeException::class);

        app(DashboardDataService::class)->forUser($user);
    }

    private function fakeWhmcs(bool &$fail): void
    {
        $fail = false;

        Http::fake(function ($request) use (&$fail) {
            if ($fail) {
                return Http::response(['result' => 'error', 'message' => 'Unavailable']);
            }

            $data = $request->data();
            $action = $data['action'] ?? null;
            $clientId = (int) ($data['clientid'] ?? $data['userid'] ?? 0);
            $emptyCustomer = $clientId === 77;

            return match ($action) {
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
                'GetClientsProducts' => Http::response($emptyCustomer
                    ? ['result' => 'success', 'products' => []]
                    : ['result' => 'success', 'products' => ['product' => [[
                        'id' => 100 + $clientId,
                        'name' => 'Product '.$clientId,
                        'domain' => 'customer'.$clientId.'.example',
                        'status' => 'Active',
                        'billingcycle' => 'Monthly',
                        'nextduedate' => '2027-01-01',
                        'recurringamount' => '9.95',
                    ]]]]),
                'GetClientsDomains' => Http::response($emptyCustomer
                    ? ['result' => 'success', 'domains' => []]
                    : ['result' => 'success', 'domains' => ['domain' => [[
                        'id' => 200 + $clientId,
                        'domainname' => 'customer'.$clientId.'.example',
                        'status' => 'Active',
                        'registrar' => 'Example',
                        'expirydate' => '2027-02-01',
                        'nextduedate' => '2027-01-01',
                        'recurringamount' => '12.00',
                    ]]]]),
                'GetInvoices' => Http::response(
                    ! $emptyCustomer && ($data['status'] ?? null) === 'Unpaid'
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
                'GetTransactions' => Http::response($emptyCustomer
                    ? ['result' => 'success', 'transactions' => []]
                    : ['result' => 'success', 'transactions' => ['transaction' => [[
                        'id' => (string) (400 + $clientId),
                        'invoiceid' => '300',
                        'gateway' => 'stripe',
                        'date' => '2026-12-02 10:00:00',
                        'description' => 'Invoice Payment',
                        'amountin' => '9.95',
                    ]]]]),
                'GetTickets' => Http::response($emptyCustomer
                    ? ['result' => 'success', 'tickets' => []]
                    : ['result' => 'success', 'tickets' => ['ticket' => [[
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
                    'announcements' => [['id' => 600, 'title' => 'Announcement', 'announcement' => '<p>Hello</p>', 'date' => '2026-12-01 10:00:00', 'published' => '1']],
                ]),
                default => Http::response(['result' => 'error', 'message' => 'Unexpected action']),
            };
        });
    }
}
