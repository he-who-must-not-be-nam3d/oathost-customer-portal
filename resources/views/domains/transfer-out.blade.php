@php
    $domainStatus = strtolower($domain->status);
    $statusTone = match (true) {
        $domainStatus === 'active' => 'green',
        str_contains($domainStatus, 'expir') => 'amber',
        str_contains($domainStatus, 'pending'), str_contains($domainStatus, 'transfer') => 'blue',
        str_contains($domainStatus, 'suspend'), str_contains($domainStatus, 'redemption'), str_contains($domainStatus, 'fail') => 'red',
        default => 'slate',
    };
@endphp

<x-layouts::portal :title="'Transfer out — '.$domain->domainName">
    <x-ui.page-header
        :title="'Transfer out '.$domain->domainName"
        description="Review the domain status and follow the registrar’s supported transfer steps."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Domains', 'url' => route('domains.index')], ['label' => $domain->domainName, 'url' => route('domains.show', $domain->id)], ['label' => 'Transfer out']]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="$statusTone" dot>{{ $domain->status }}</x-ui.badge>
            <x-ui.button href="{{ route('domains.show', $domain->id) }}" variant="secondary" icon="arrow_back">Back to domain</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="flex flex-col gap-4 lg:col-span-2">
            <x-ui.card title="Current domain status" description="WHMCS is authoritative for the domain record.">
                <x-ui.detail-list>
                    <x-ui.detail-item label="Domain">{{ $domain->domainName }}</x-ui.detail-item>
                    <x-ui.detail-item label="Status"><x-ui.badge :tone="$statusTone" dot>{{ $domain->status }}</x-ui.badge></x-ui.detail-item>
                    <x-ui.detail-item label="Registrar">{{ $domain->registrar ?: 'Not provided by WHMCS' }}</x-ui.detail-item>
                    <x-ui.detail-item label="Expiry date">{{ auth()->user()->formatDateTime($domain->expiryDate, true) }}</x-ui.detail-item>
                    <x-ui.detail-item label="Registrar lock"><x-ui.badge tone="slate">Not provided by WHMCS</x-ui.badge></x-ui.detail-item>
                </x-ui.detail-list>
            </x-ui.card>

            <x-ui.card title="Transfer instructions">
                <ol class="flex flex-col gap-4">
                    <li class="flex gap-3">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-variant font-label text-label-md text-primary">1</span>
                        <div><p class="font-label text-title-sm text-on-surface">Check transfer eligibility</p><p class="mt-0.5 text-body-sm text-on-surface-variant">Confirm the domain and TLD can be transferred, and check any registrar-specific waiting periods.</p></div>
                    </li>
                    <li class="flex gap-3">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-variant font-label text-label-md text-primary">2</span>
                        <div><p class="font-label text-title-sm text-on-surface">Unlock the domain in WHMCS</p><p class="mt-0.5 text-body-sm text-on-surface-variant">The portal does not receive lock state or have permission to change it. Use the registrar controls in WHMCS when this TLD supports unlocking.</p></div>
                    </li>
                    <li class="flex gap-3">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-variant font-label text-label-md text-primary">3</span>
                        <div><p class="font-label text-title-sm text-on-surface">Request the EPP / Auth code securely</p><p class="mt-0.5 text-body-sm text-on-surface-variant">This portal never displays or stores authorization codes. Request it through the registrar’s supported WHMCS flow.</p></div>
                    </li>
                    <li class="flex gap-3">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-variant font-label text-label-md text-primary">4</span>
                        <div><p class="font-label text-title-sm text-on-surface">Start the transfer with the gaining registrar</p><p class="mt-0.5 text-body-sm text-on-surface-variant">Follow that registrar’s instructions and track progress in WHMCS. Timing and confirmation requirements vary by TLD.</p></div>
                    </li>
                </ol>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-4">
            <x-ui.card title="Transfer status">
                @if ($transferEvent && $transferEvent->status === 'processed')
                    <x-ui.alert tone="success">WHMCS recorded a domain transfer completion event on {{ auth()->user()->formatDateTime($transferEvent->occurred_at, true) }}.</x-ui.alert>
                @elseif ($transferEvent)
                    <x-ui.alert tone="warning">A transfer completion event was received and is {{ $transferEvent->status }} in the portal sync queue.</x-ui.alert>
                @else
                    <x-ui.empty-state title="No transfer in progress reported" description="WHMCS has not supplied a transfer status for this domain." icon="sync" />
                @endif
            </x-ui.card>

            <x-ui.card title="Primary actions" description="Actions are handed off to WHMCS so the registrar can enforce TLD-specific rules.">
                <div class="flex flex-col items-start gap-3">
                    @if ($detailsUrl)
                        <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" icon="security">Review lock and unlock domain</x-ui.button>
                        <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" variant="secondary" icon="security">Request EPP / Auth code</x-ui.button>
                    @else
                        <x-ui.alert tone="warning">WHMCS management links are not configured. Contact support for registrar instructions.</x-ui.alert>
                    @endif
                </div>
                <p class="mt-4 text-body-sm text-on-surface-variant">Confirm each operation in the registrar flow. Availability depends on registrar permissions and the domain extension.</p>
            </x-ui.card>
        </div>
    </div>
</x-layouts::portal>
