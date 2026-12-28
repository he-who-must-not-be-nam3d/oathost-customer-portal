@php
    $domainStatus = strtolower($domain->status);
    $statusTone = match (true) {
        $domainStatus === 'active' => 'green',
        str_contains($domainStatus, 'expir') => 'amber',
        str_contains($domainStatus, 'pending'), str_contains($domainStatus, 'transfer') => 'blue',
        str_contains($domainStatus, 'suspend'), str_contains($domainStatus, 'redemption'), str_contains($domainStatus, 'fail') => 'red',
        default => 'slate',
    };
    $transferHelpUrl = route('support.tickets.create', [
        'subject' => 'Domain transfer out: '.$domain->domainName,
        'message' => "Hello,\n\nI would like help transferring my domain ".$domain->domainName." to another registrar.\n\nRequest:\n",
    ]);
    $authCodeUrl = route('support.tickets.create', [
        'subject' => 'Transfer authorization help: '.$domain->domainName,
        'message' => "Hello,\n\nI need help with transfer authorization for ".$domain->domainName.".\n\nPlease let me know the next steps.\n",
    ]);
@endphp

<x-layouts::portal :title="'Transfer out — '.$domain->domainName">
    <x-ui.page-header
        :title="'Transfer out '.$domain->domainName"
        description="Review the domain status and follow the steps to transfer out."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Domains', 'url' => route('domains.index')], ['label' => $domain->domainName, 'url' => route('domains.show', $domain->id)], ['label' => 'Transfer out']]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="$statusTone" dot>{{ $domain->status }}</x-ui.badge>
            <x-ui.button href="{{ route('domains.show', $domain->id) }}" variant="secondary" icon="arrow_back">Back to domain</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="flex flex-col gap-4 lg:col-span-2">
            <x-ui.card title="Current domain status" description="Current registration details.">
                <x-ui.detail-list>
                    <x-ui.detail-item label="Domain">{{ $domain->domainName }}</x-ui.detail-item>
                    <x-ui.detail-item label="Status"><x-ui.badge :tone="$statusTone" dot>{{ $domain->status }}</x-ui.badge></x-ui.detail-item>
                    <x-ui.detail-item label="Registrar">{{ $domain->registrar ?: 'Not provided' }}</x-ui.detail-item>
                    <x-ui.detail-item label="Expiry date">{{ auth()->user()->formatDateTime($domain->expiryDate, true) }}</x-ui.detail-item>
                    <x-ui.detail-item label="Registrar lock"><x-ui.badge tone="slate">Contact support</x-ui.badge></x-ui.detail-item>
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
                        <div><p class="font-label text-title-sm text-on-surface">Unlock the domain</p><p class="mt-0.5 text-body-sm text-on-surface-variant">Registrar lock status is not shown in the portal. Contact support to check or change the lock when this TLD supports unlocking.</p></div>
                    </li>
                    <li class="flex gap-3">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-variant font-label text-label-md text-primary">3</span>
                        <div><p class="font-label text-title-sm text-on-surface">Request the EPP / Auth code securely</p><p class="mt-0.5 text-body-sm text-on-surface-variant">The portal never displays or stores authorization codes. Contact support if you need help with transfer authorization.</p></div>
                    </li>
                    <li class="flex gap-3">
                        <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-surface-variant font-label text-label-md text-primary">4</span>
                        <div><p class="font-label text-title-sm text-on-surface">Start the transfer with the gaining registrar</p><p class="mt-0.5 text-body-sm text-on-surface-variant">Follow that registrar’s instructions and approve any confirmation request. Timing and confirmation requirements vary by TLD.</p></div>
                    </li>
                </ol>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-4">
            <x-ui.card title="Transfer status">
                @if ($transferEvent && $transferEvent->status === 'processed')
                    <x-ui.alert tone="success">A domain transfer completion event was recorded on {{ auth()->user()->formatDateTime($transferEvent->occurred_at, true) }}.</x-ui.alert>
                @elseif ($transferEvent)
                    <x-ui.alert tone="warning">A transfer completion event was received and is {{ $transferEvent->status }} in the portal sync queue.</x-ui.alert>
                @else
                    <x-ui.empty-state title="No transfer in progress reported" description="No transfer status is available for this domain yet." icon="sync" />
                @endif
            </x-ui.card>

            <x-ui.card title="Need help?" description="Contact support for registrar actions and transfer guidance.">
                <div class="flex flex-col items-start gap-3">
                    <x-ui.button :href="$transferHelpUrl" icon="lock">Request lock or unlock help</x-ui.button>
                    <x-ui.button :href="$authCodeUrl" variant="secondary" icon="key">Request transfer authorization help</x-ui.button>
                </div>
                <p class="mt-4 text-body-sm text-on-surface-variant">Availability depends on registrar permissions and the domain extension.</p>
            </x-ui.card>
        </div>
    </div>
</x-layouts::portal>
