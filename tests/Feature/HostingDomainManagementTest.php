<?php

namespace Tests\Feature;

use App\Integrations\DNS\DnsProvider;
use App\Integrations\DNS\DnsRecord;
use App\Integrations\DNS\DnsRecordInput;
use App\Livewire\Domains\ManageDnsRecords;
use App\Models\User;
use App\Models\WhmcsEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class HostingDomainManagementTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://billing.example',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'dns.provider' => null,
        ]);

        $this->fakeWhmcsHttp();
    }

    public function test_customer_can_view_only_their_hosting_services_and_domains(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/services')
            ->assertOk()
            ->assertSee('Business Hosting')
            ->assertSee(route('hosting.show', 2001));

        $this->actingAs($user)
            ->get('/services/2001')
            ->assertOk()
            ->assertSee('Registration date')
            ->assertSee('Request cancellation in WHMCS')
            ->assertDontSee('demostore');

        $this->actingAs($user)
            ->get('/services/2999')
            ->assertNotFound();

        $this->actingAs($user)
            ->get('/domains/3001')
            ->assertOk()
            ->assertSee('demo-store.example')
            ->assertSee('ns1.demo-registrar.example')
            ->assertSee('Auto-renewal')
            ->assertSee('Enabled');

        $this->actingAs($user)
            ->get('/domains/3999')
            ->assertNotFound();

        $this->actingAs($user)
            ->get('/domains/3001/dns')
            ->assertOk()
            ->assertSee('DNS provider not connected')
            ->assertSee('No DNS changes have been submitted');
    }

    public function test_domain_list_supports_search_filtering_summary_and_pagination(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/domains')
            ->assertOk()
            ->assertSee('Total domains')
            ->assertSee('Active domains')
            ->assertSee('Expiring soon')
            ->assertSee('Expired domains')
            ->assertSee('Registration date')
            ->assertSee('Auto-renewal')
            ->assertSee('demo-store.example')
            ->assertSee('Domain state guide');

        $this->actingAs($user)
            ->get('/domains?q=portfolio&status=Active&registrar=Demo%20Registrar&renewal=enabled')
            ->assertOk()
            ->assertSee('portfolio.example')
            ->assertDontSee('demo-store.example');

        $this->actingAs($user)
            ->get('/domains?q=missing-domain')
            ->assertOk()
            ->assertSee('No matching domains');
    }

    public function test_domain_management_tabs_and_transfer_flows_use_whmcs_handoffs(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/domains/3001?tab=security')
            ->assertOk()
            ->assertSee('A lock helps prevent unauthorized transfers')
            ->assertSee('never revealed or stored', false);

        $this->actingAs($user)
            ->get('/domains/3001/transfer-out')
            ->assertOk()
            ->assertSee('Transfer instructions')
            ->assertSee('Request EPP / Auth code')
            ->assertSee('No transfer in progress reported');

        $this->actingAs($user)
            ->get('/domains/transfer-in?domain=example.com')
            ->assertOk()
            ->assertSee('WHMCS has transfer pricing configured for .com')
            ->assertSee('14.95')
            ->assertSee('The portal does not collect, store or display an authorization code.');
    }

    public function test_domain_activity_is_scoped_to_the_customer_and_domain(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        WhmcsEvent::query()->create([
            'event_id' => 'domain-renewal-3001',
            'event' => 'domain.renewed',
            'client_id' => 1001,
            'resource_type' => 'domain',
            'resource_id' => '3001',
            'occurred_at' => now()->subDay(),
            'status' => 'processed',
            'attempts' => 1,
        ]);
        WhmcsEvent::query()->create([
            'event_id' => 'domain-renewal-other-customer',
            'event' => 'domain.renewed',
            'client_id' => 2002,
            'resource_type' => 'domain',
            'resource_id' => '3001',
            'occurred_at' => now(),
            'status' => 'processed',
            'attempts' => 1,
        ]);

        $this->actingAs($user)
            ->get('/domains/3001?tab=activity')
            ->assertOk()
            ->assertSee('Renewal recorded')
            ->assertDontSee('domain-renewal-other-customer');
    }

    public function test_dns_record_deletion_uses_shared_modal_confirmation(): void
    {
        FakeDnsProvider::$records = [
            new DnsRecord('record-1', 'A', '@', '203.0.113.10', 3600),
        ];

        $this->app->instance(FakeDnsProvider::class, new FakeDnsProvider);
        config(['dns.provider' => FakeDnsProvider::class]);

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user);

        Livewire::test(ManageDnsRecords::class, ['domainId' => 3001])
            ->assertSee('203.0.113.10')
            ->assertDontSee('wire:confirm', false)
            ->call('confirmDelete', 'record-1')
            ->assertSet('pendingDeleteId', 'record-1')
            ->call('deletePendingRecord')
            ->assertSet('pendingDeleteId', null)
            ->assertSee('DNS record deleted.')
            ->assertSee('No DNS records were returned for this domain.');

        $this->assertSame([], FakeDnsProvider::$records);
    }
}

final class FakeDnsProvider implements DnsProvider
{
    /** @var array<int, DnsRecord> */
    public static array $records = [];

    public function records(string $zone): array
    {
        return array_values(self::$records);
    }

    public function createRecord(string $zone, DnsRecordInput $record): void
    {
        self::$records[] = new DnsRecord(
            'record-'.(count(self::$records) + 1),
            $record->type,
            $record->name,
            $record->content,
            $record->ttl,
            $record->priority,
        );
    }

    public function updateRecord(string $zone, string $recordId, DnsRecordInput $record): void
    {
        foreach (self::$records as $index => $existing) {
            if ($existing->id === $recordId) {
                self::$records[$index] = new DnsRecord(
                    $recordId,
                    $record->type,
                    $record->name,
                    $record->content,
                    $record->ttl,
                    $record->priority,
                );
            }
        }
    }

    public function deleteRecord(string $zone, string $recordId): void
    {
        self::$records = array_values(array_filter(
            self::$records,
            static fn (DnsRecord $record): bool => $record->id !== $recordId,
        ));
    }
}
