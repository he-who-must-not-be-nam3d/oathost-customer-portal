<?php

namespace App\Livewire\Domains;

use App\Integrations\DNS\DnsProvider;
use App\Integrations\DNS\DnsProviderRegistry;
use App\Integrations\DNS\DnsRecord;
use App\Integrations\DNS\DnsRecordInput;
use App\Integrations\WHMCS\DTOs\Domain;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class ManageDnsRecords extends Component
{
    private const RECORD_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA'];

    #[Locked]
    public int $domainId;

    #[Locked]
    public string $domainName;

    #[Locked]
    public ?string $editingRecordId = null;

    public array $records = [];

    #[Locked]
    public ?string $pendingDeleteId = null;

    public string $type = 'A';

    public string $name = '@';

    public string $content = '';

    public int $ttl = 3600;

    public ?int $priority = null;

    public ?string $errorMessage = null;

    public ?string $statusMessage = null;

    public bool $providerAvailable = false;

    public function mount(int $domainId, WhmcsDashboardReader $reader, DnsProviderRegistry $providers): void
    {
        $this->domainId = $domainId;
        $domain = $this->ownedDomain($reader);
        $this->domainName = $domain->domainName;
        $this->providerAvailable = $providers->provider() !== null;
        $this->loadRecords($providers);
    }

    public function saveRecord(WhmcsDashboardReader $reader, DnsProviderRegistry $providers): void
    {
        $domain = $this->ownedDomain($reader);
        $provider = $providers->provider();

        if ($provider === null) {
            $this->errorMessage = 'DNS record management is not connected yet.';

            return;
        }

        $record = $this->validatedRecord();

        try {
            if ($this->editingRecordId === null) {
                $provider->createRecord($domain->domainName, $record);
                $this->statusMessage = 'DNS record added.';
            } else {
                $this->findOwnedRecord($provider, $domain->domainName, $this->editingRecordId);
                $provider->updateRecord($domain->domainName, $this->editingRecordId, $record);
                $this->statusMessage = 'DNS record updated.';
            }

            $this->resetForm();
            $this->loadRecords($providers);
        } catch (Throwable $exception) {
            $this->logProviderFailure($exception);
            $this->errorMessage = 'The DNS provider could not save this record. Please try again.';
        }
    }

    public function editRecord(string $recordId, WhmcsDashboardReader $reader, DnsProviderRegistry $providers): void
    {
        $domain = $this->ownedDomain($reader);
        $provider = $providers->provider();

        if ($provider === null) {
            $this->errorMessage = 'DNS record management is not connected yet.';

            return;
        }

        try {
            $record = $this->findOwnedRecord($provider, $domain->domainName, $recordId);
            $this->editingRecordId = $record->id;
            $this->type = $record->type;
            $this->name = $record->name;
            $this->content = $record->content;
            $this->ttl = $record->ttl;
            $this->priority = $record->priority;
            $this->errorMessage = null;
            $this->statusMessage = null;
        } catch (Throwable $exception) {
            $this->logProviderFailure($exception);
            $this->errorMessage = 'This DNS record is no longer available. Refresh and try again.';
        }
    }

    public function deleteRecord(string $recordId, WhmcsDashboardReader $reader, DnsProviderRegistry $providers): bool
    {
        $domain = $this->ownedDomain($reader);
        $provider = $providers->provider();

        if ($provider === null) {
            $this->errorMessage = 'DNS record management is not connected yet.';

            return false;
        }

        try {
            $record = $this->findOwnedRecord($provider, $domain->domainName, $recordId);
            $provider->deleteRecord($domain->domainName, $record->id);
            $this->statusMessage = 'DNS record deleted.';
            $this->loadRecords($providers);

            return true;
        } catch (Throwable $exception) {
            $this->logProviderFailure($exception);
            $this->errorMessage = 'The DNS provider could not delete this record. Please try again.';

            return false;
        }
    }

    public function confirmDelete(string $recordId): void
    {
        $this->pendingDeleteId = $recordId;
        $this->errorMessage = null;
    }

    public function cancelDelete(): void
    {
        $this->pendingDeleteId = null;
    }

    public function deletePendingRecord(WhmcsDashboardReader $reader, DnsProviderRegistry $providers): void
    {
        if ($this->pendingDeleteId === null) {
            return;
        }

        if ($this->deleteRecord($this->pendingDeleteId, $reader, $providers)) {
            $this->pendingDeleteId = null;
            $this->dispatch('close-modal', name: 'delete-dns-record');
        }
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
        $this->errorMessage = null;
        $this->statusMessage = null;
    }

    public function render(): View
    {
        return view('livewire.domains.manage-dns-records');
    }

    private function loadRecords(DnsProviderRegistry $providers): void
    {
        $provider = $providers->provider();
        $this->providerAvailable = $provider !== null;
        $this->records = [];

        if ($provider === null) {
            return;
        }

        try {
            $this->records = array_map(
                static fn (DnsRecord $record): array => [
                    'id' => $record->id,
                    'type' => $record->type,
                    'name' => $record->name,
                    'content' => $record->content,
                    'ttl' => $record->ttl,
                    'priority' => $record->priority,
                ],
                $provider->records($this->domainName),
            );
            $this->errorMessage = null;
        } catch (Throwable $exception) {
            $this->logProviderFailure($exception);
            $this->errorMessage = 'DNS records could not be loaded from the provider.';
        }
    }

    private function ownedDomain(WhmcsDashboardReader $reader): Domain
    {
        $user = Auth::user();

        abort_unless(
            $user instanceof User
                && $user->isProvisioned()
                && $user->whmcs_customer_id !== null
                && $user->whmcs_customer_id > 0,
            404,
        );

        try {
            $domain = $reader->domain($user->whmcs_customer_id, $this->domainId);
        } catch (Throwable $exception) {
            Log::warning('Domain ownership could not be verified for DNS access.', [
                'user_id' => $user->getKey(),
                'domain_id' => $this->domainId,
                'exception' => $exception::class,
            ]);

            abort(503);
        }

        abort_if($domain === null, 404);

        return $domain;
    }

    private function validatedRecord(): DnsRecordInput
    {
        $contentRules = match (strtoupper($this->type)) {
            'A' => ['required', 'string', 'ip:ipv4', 'max:4096'],
            'AAAA' => ['required', 'string', 'ip:ipv6', 'max:4096'],
            default => ['required', 'string', 'max:4096'],
        };

        $data = $this->validate([
            'type' => ['required', Rule::in(self::RECORD_TYPES)],
            'name' => ['required', 'string', 'max:253', 'regex:/^[A-Za-z0-9_*.@-]+$/'],
            'content' => $contentRules,
            'ttl' => ['required', 'integer', 'min:60', 'max:604800'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535', 'required_if:type,MX', 'required_if:type,SRV'],
        ]);

        return new DnsRecordInput(
            type: strtoupper($data['type']),
            name: trim($data['name']),
            content: trim($data['content']),
            ttl: (int) $data['ttl'],
            priority: isset($data['priority']) ? (int) $data['priority'] : null,
        );
    }

    private function findOwnedRecord(DnsProvider $provider, string $domainName, string $recordId): DnsRecord
    {
        foreach ($provider->records($domainName) as $record) {
            if ($record instanceof DnsRecord && hash_equals($record->id, $recordId)) {
                return $record;
            }
        }

        abort(404);
    }

    private function resetForm(): void
    {
        $this->editingRecordId = null;
        $this->type = 'A';
        $this->name = '@';
        $this->content = '';
        $this->ttl = 3600;
        $this->priority = null;
        $this->resetValidation();
    }

    private function logProviderFailure(Throwable $exception): void
    {
        Log::warning('DNS provider operation failed.', [
            'domain_id' => $this->domainId,
            'exception' => $exception::class,
        ]);
    }
}
