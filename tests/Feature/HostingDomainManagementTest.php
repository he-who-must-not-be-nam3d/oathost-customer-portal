<?php

namespace Tests\Feature;

use App\Integrations\DNS\DnsProvider;
use App\Integrations\DNS\DnsRecord;
use App\Integrations\DNS\DnsRecordInput;
use App\Livewire\Domains\ManageDnsRecords;
use App\Models\User;
use App\Models\WhmcsEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
            ->assertSee('Request cancellation')
            ->assertSee(route('support.tickets.create'), false)
            ->assertDontSee('WHMCS')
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
            ->assertSee('Enabled')
            ->assertDontSee('WHMCS');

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
            ->assertSee('Domain state guide')
            ->assertDontSee('Apply filters')
            ->assertSee('data-async-table-filter', false)
            ->assertSee('data-async-filter-field', false);

        $this->actingAs($user)
            ->get('/domains?q=portfolio&status=Active&registrar=Demo%20Registrar&renewal=enabled')
            ->assertOk()
            ->assertSee('portfolio.example')
            ->assertDontSee('demo-store.example');

        $this->actingAs($user)
            ->get('/domains?q=missing-domain')
            ->assertOk()
            ->assertSee('No matching domains');

        $asyncResponse = $this->actingAs($user)->getJson('/domains?q=portfolio&status=Active');
        $asyncResponse->assertOk()->assertJsonStructure(['html']);
        $this->assertStringContainsString('portfolio.example', $asyncResponse->json('html'));
        $this->assertStringContainsString('Domain name', $asyncResponse->json('html'));
        $this->assertStringNotContainsString('<html', $asyncResponse->json('html'));
    }

    public function test_domain_management_tabs_and_transfer_flows_use_portal_actions(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/domains/3001?tab=security')
            ->assertOk()
            ->assertSee('A lock helps prevent unauthorized transfers')
            ->assertSee('never revealed or stored', false)
            ->assertSee('Request lock help')
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/domains/3001/transfer-out')
            ->assertOk()
            ->assertSee('Transfer instructions')
            ->assertSee('Request the EPP / Auth code securely')
            ->assertSee('No transfer in progress reported')
            ->assertSee('Request lock or unlock help')
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/domains/transfer-in?domain=example.com')
            ->assertOk()
            ->assertSee('Transfer pricing is available for .com')
            ->assertSee('14.95')
            ->assertSee('The portal does not collect, store or display an authorization code.');
    }

    public function test_customer_can_update_owned_domain_nameservers_and_auto_renewal(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->post('/domains/3001/nameservers', [
                'ns1' => 'NS1.NEW.EXAMPLE',
                'ns2' => 'ns2.new.example',
                'ns3' => 'ns3.new.example',
            ])
            ->assertRedirect(route('domains.show', ['domain' => 3001, 'tab' => 'nameservers']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Nameservers were updated.');

        $this->actingAs($user)
            ->get('/domains/3001?tab=nameservers')
            ->assertOk()
            ->assertSee('ns1.new.example')
            ->assertSee('ns3.new.example')
            ->assertDontSee('WHMCS');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['action'] ?? '') === 'DomainUpdateNameservers'
                && (int) $data['domainid'] === 3001
                && $data['ns1'] === 'ns1.new.example'
                && $data['ns2'] === 'ns2.new.example'
                && $data['ns3'] === 'ns3.new.example';
        });

        $this->actingAs($user)
            ->from('/domains/3001?tab=nameservers')
            ->post('/domains/3001/nameservers', [
                'ns1' => 'ns1.new.example',
                'ns2' => 'ns2.new.example',
                'ns4' => 'ns4.new.example',
            ])
            ->assertRedirect(route('domains.show', ['domain' => 3001, 'tab' => 'nameservers']))
            ->assertSessionHasErrors('ns3');

        $this->actingAs($user)
            ->from('/domains/3001?tab=nameservers')
            ->post('/domains/3001/nameservers', [
                'ns1' => 'not a hostname',
                'ns2' => 'ns2.new.example',
            ])
            ->assertSessionHasErrors('ns1');

        $this->actingAs($user)
            ->post('/domains/3001/renewal', ['auto_renew' => '0'])
            ->assertRedirect(route('domains.show', ['domain' => 3001, 'tab' => 'renewal']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Renewal settings were updated.');

        $this->actingAs($user)
            ->get('/domains/3001')
            ->assertOk()
            ->assertSee('Disabled')
            ->assertDontSee('WHMCS');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['action'] ?? '') === 'UpdateClientDomain'
                && (int) $data['domainid'] === 3001
                && $data['donotrenew'] === true;
        });

        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        $this->actingAs($otherUser)
            ->post('/domains/3001/nameservers', [
                'ns1' => 'ns1.attacker.example',
                'ns2' => 'ns2.attacker.example',
            ])
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->post('/domains/3001/renewal', ['auto_renew' => '1'])
            ->assertNotFound();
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
            ->assertDispatched('close-modal')
            ->assertSee('DNS record deleted.')
            ->assertSee('No DNS records were returned for this domain.');

        $this->assertSame([], FakeDnsProvider::$records);
    }

    public function test_failed_dns_record_deletion_keeps_the_modal_open_for_retry(): void
    {
        FakeDnsProvider::$records = [
            new DnsRecord('record-1', 'A', '@', '203.0.113.10', 3600),
        ];
        FakeDnsProvider::$failDelete = true;

        $this->app->instance(FakeDnsProvider::class, new FakeDnsProvider);
        config(['dns.provider' => FakeDnsProvider::class]);

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user);

        try {
            Livewire::test(ManageDnsRecords::class, ['domainId' => 3001])
                ->call('confirmDelete', 'record-1')
                ->assertSet('errorMessage', null)
                ->call('deletePendingRecord')
                ->assertSet('pendingDeleteId', 'record-1')
                ->assertSet('errorMessage', 'The DNS provider could not delete this record. Please try again.')
                ->assertSee('The DNS provider could not delete this record. Please try again.')
                ->assertNotDispatched('close-modal');
        } finally {
            FakeDnsProvider::$failDelete = false;
        }
    }
}

final class FakeDnsProvider implements DnsProvider
{
    /** @var array<int, DnsRecord> */
    public static array $records = [];

    public static bool $failDelete = false;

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
        if (self::$failDelete) {
            throw new \RuntimeException('Provider delete failed');
        }

        self::$records = array_values(array_filter(
            self::$records,
            static fn (DnsRecord $record): bool => $record->id !== $recordId,
        ));
    }
}
