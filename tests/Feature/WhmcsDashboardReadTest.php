<?php

namespace Tests\Feature;

use App\Integrations\WHMCS\WhmcsApiException;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhmcsDashboardReadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://whmcs.example',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.timeout' => 5,
        ]);
    }

    public function test_customer_summary_maps_fields_and_uses_the_requested_client(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'client' => [
                    'id' => 10,
                    'fullname' => 'Jane Doe',
                    'email' => 'jane@example.com',
                    'status' => 'Active',
                    'currency_code' => 'USD',
                ],
            ]),
        ]);

        $customer = app(WhmcsDashboardReader::class)->customerSummary(10);

        $this->assertSame(10, $customer->id);
        $this->assertSame('Jane Doe', $customer->name);
        $this->assertSame('jane@example.com', $customer->email);
        $this->assertSame('Active', $customer->status);
        $this->assertSame('USD', $customer->currencyCode);

        Http::assertSent(fn ($request): bool => $request->data()['action'] === 'GetClientsDetails'
            && $request->data()['clientid'] === 10);
    }

    public function test_sections_map_whmcs_list_shapes_and_dates(): void
    {
        Http::fake(function ($request) {
            return match ($request->data()['action'] ?? null) {
                'GetClientsProducts' => Http::response([
                    'result' => 'success',
                    'totalresults' => 2,
                    'products' => ['product' => [
                        [
                            'id' => 301,
                            'translated_name' => 'Business Hosting',
                            'domain' => 'example.com',
                            'status' => 'Active',
                            'billingcycle' => 'Monthly',
                            'nextduedate' => '2027-01-15',
                            'recurringamount' => '19.95',
                        ],
                        [
                            'id' => 302,
                            'name' => 'Starter Hosting',
                            'domain' => '',
                            'status' => 'Suspended',
                            'billingcycle' => 'Annually',
                            'nextduedate' => '0000-00-00',
                            'recurringamount' => '99.00',
                        ],
                    ]],
                ]),
                'GetClientsDomains' => Http::response([
                    'result' => 'success',
                    'domains' => ['domain' => [
                        'id' => 401,
                        'domainname' => 'example.com',
                        'status' => 'Active',
                        'registrar' => 'Example Registrar',
                        'expirydate' => '2027-05-01',
                        'nextduedate' => '2027-04-01',
                        'recurringamount' => '15.00',
                    ]],
                ]),
                'GetInvoices' => Http::response([
                    'result' => 'success',
                    'invoices' => [[
                        'id' => 501,
                        'invoicenum' => 'INV-501',
                        'date' => '2026-12-01',
                        'duedate' => '2026-12-08',
                        'total' => '19.95',
                        'status' => 'Unpaid',
                        'currencycode' => 'USD',
                    ]],
                ]),
                'GetTickets' => Http::response([
                    'result' => 'success',
                    'tickets' => ['ticket' => [[
                        'id' => 601,
                        'tid' => 'TICKET-601',
                        'subject' => 'Help with hosting',
                        'status' => 'Open',
                        'priority' => 'Medium',
                        'deptid' => '3',
                        'lastreply' => '2026-12-20 11:30:00',
                    ]]],
                ]),
                'GetAnnouncements' => Http::response([
                    'result' => 'success',
                    'announcements' => [
                        [
                            'id' => 701,
                            'title' => 'Older update',
                            'announcement' => '<p>Older</p>',
                            'date' => '2026-11-01 09:00:00',
                            'published' => '1',
                        ],
                        [
                            'id' => 702,
                            'title' => 'Draft update',
                            'announcement' => '<p>Draft</p>',
                            'date' => '2026-12-20 09:00:00',
                            'published' => '0',
                        ],
                        [
                            'id' => 703,
                            'title' => 'New update',
                            'announcement' => '<p>New</p>',
                            'date' => '2026-12-19 09:00:00',
                            'published' => '1',
                        ],
                    ],
                ]),
                default => Http::response(['result' => 'error', 'message' => 'Unexpected action'], 500),
            };
        });

        $reader = app(WhmcsDashboardReader::class);

        $services = $reader->hostingServices(10);
        $this->assertCount(2, $services);
        $this->assertSame('Business Hosting', $services[0]->productName);
        $this->assertSame('example.com', $services[0]->domain);
        $this->assertTrue($services[0]->isActive());
        $this->assertSame('2027-01-15', $services[0]->nextDueDate?->toDateString());
        $this->assertNull($services[1]->domain);
        $this->assertTrue($services[1]->isSuspended());
        $this->assertNull($services[1]->nextDueDate);

        $domains = $reader->domains(10);
        $this->assertCount(1, $domains);
        $this->assertSame('example.com', $domains[0]->domainName);
        $this->assertSame('2027-05-01', $domains[0]->expiryDate?->toDateString());

        $invoices = $reader->invoices(10, 5, 'Unpaid');
        $this->assertCount(1, $invoices);
        $this->assertSame('INV-501', $invoices[0]->number);
        $this->assertSame('19.95', $invoices[0]->total);
        $this->assertTrue($invoices[0]->isOutstanding());

        $tickets = $reader->openTickets(10);
        $this->assertCount(1, $tickets);
        $this->assertSame('TICKET-601', $tickets[0]->ticketNumber);
        $this->assertSame(3, $tickets[0]->departmentId);

        $announcements = $reader->announcements();
        $this->assertCount(2, $announcements);
        $this->assertSame(703, $announcements[0]->id);
        $this->assertSame(701, $announcements[1]->id);

        Http::assertSent(fn ($request): bool => $request->data()['action'] === 'GetClientsProducts'
            && $request->data()['clientid'] === 10);
        Http::assertSent(fn ($request): bool => $request->data()['action'] === 'GetClientsDomains'
            && $request->data()['clientid'] === 10);
        Http::assertSent(fn ($request): bool => $request->data()['action'] === 'GetInvoices'
            && $request->data()['userid'] === 10
            && $request->data()['status'] === 'Unpaid');
        Http::assertSent(fn ($request): bool => $request->data()['action'] === 'GetTickets'
            && $request->data()['clientid'] === 10
            && $request->data()['status'] === 'All Active Tickets');
    }

    public function test_recent_payments_only_include_payments_sorted_newest_first(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'transactions' => ['transaction' => [
                    [
                        'id' => '11',
                        'invoiceid' => '501',
                        'gateway' => 'stripe',
                        'date' => '2026-12-01 10:00:00',
                        'description' => 'Invoice Payment',
                        'amountin' => '19.95',
                    ],
                    [
                        'id' => '12',
                        'invoiceid' => '502',
                        'gateway' => 'stripe',
                        'date' => '2026-12-05 10:00:00',
                        'description' => 'Invoice Payment',
                        'amountin' => '29.95',
                    ],
                    [
                        'id' => '13',
                        'invoiceid' => '501',
                        'gateway' => 'stripe',
                        'date' => '2026-12-06 10:00:00',
                        'description' => 'Refund',
                        'amountin' => '0.00',
                    ],
                ]],
            ]),
        ]);

        $payments = app(WhmcsDashboardReader::class)->recentPayments(10, 1);

        $this->assertCount(1, $payments);
        $this->assertSame(12, $payments[0]->id);
        $this->assertSame(502, $payments[0]->invoiceId);
        $this->assertSame('29.95', $payments[0]->amount);
    }

    public function test_empty_sections_return_empty_arrays(): void
    {
        Http::fake(function ($request) {
            return match ($request->data()['action'] ?? null) {
                'GetClientsProducts' => Http::response(['result' => 'success', 'products' => []]),
                'GetClientsDomains' => Http::response(['result' => 'success', 'totalresults' => 0, 'domains' => '']),
                'GetInvoices' => Http::response(['result' => 'success', 'invoices' => ['invoice' => []]]),
                'GetTransactions' => Http::response(['result' => 'success']),
                'GetTickets' => Http::response(['result' => 'success', 'tickets' => null]),
                'GetAnnouncements' => Http::response(['result' => 'success', 'announcements' => []]),
                default => Http::response(['result' => 'error'], 500),
            };
        });

        $reader = app(WhmcsDashboardReader::class);

        $this->assertSame([], $reader->hostingServices(10));
        $this->assertSame([], $reader->domains(10));
        $this->assertSame([], $reader->invoices(10));
        $this->assertSame([], $reader->recentPayments(10));
        $this->assertSame([], $reader->openTickets(10));
        $this->assertSame([], $reader->announcements());
    }

    public function test_customer_summary_rejects_a_mismatched_customer_id(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'client' => ['id' => 99],
            ]),
        ]);

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('invalid customer match');

        app(WhmcsDashboardReader::class)->customerSummary(10);
    }

    public function test_malformed_customer_response_is_rejected(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'client' => 'not-an-array',
            ]),
        ]);

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('invalid client');

        app(WhmcsDashboardReader::class)->customerSummary(10);
    }

    public function test_malformed_service_list_is_rejected(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'products' => 'not-a-list',
            ]),
        ]);

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('invalid products');

        app(WhmcsDashboardReader::class)->hostingServices(10);
    }

    public function test_malformed_service_record_is_rejected(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'products' => ['product' => [['name' => 'Missing ID']]],
            ]),
        ]);

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('invalid product ID');

        app(WhmcsDashboardReader::class)->hostingServices(10);
    }

    public function test_whmcs_error_response_is_mapped_to_exception(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'error',
                'message' => 'Client Not Found',
            ]),
        ]);

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('Client Not Found');

        app(WhmcsDashboardReader::class)->customerSummary(10);
    }

    public function test_connection_failure_is_mapped_to_exception(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection timed out.');
        });

        $this->expectException(WhmcsApiException::class);
        $this->expectExceptionMessage('could not be reached');

        app(WhmcsDashboardReader::class)->customerSummary(10);
    }
}
