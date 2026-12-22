<x-layouts::portal :title="$service->productName">
    <x-ui.page-header
        :title="$service->productName"
        :description="'Hosting service #'.$service->id.' · '.($service->domain ?: 'No domain assigned')"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Hosting services', 'url' => route('hosting.index')], ['label' => $service->productName]]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="strtolower($service->status) === 'active' ? 'green' : (strtolower($service->status) === 'suspended' ? 'amber' : 'slate')" dot>
                {{ $service->status }}
            </x-ui.badge>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card title="Service details" description="Commercial service data is read from WHMCS.">
        <x-ui.detail-list>
            <x-ui.detail-item label="Product">{{ $service->productName }}</x-ui.detail-item>
            <x-ui.detail-item label="Associated domain">{{ $service->domain ?: '—' }}</x-ui.detail-item>
            <x-ui.detail-item label="Status">{{ $service->status }}</x-ui.detail-item>
            <x-ui.detail-item label="Billing cycle">{{ $service->billingCycle ?: '—' }}</x-ui.detail-item>
            <x-ui.detail-item label="Registration date">{{ auth()->user()->formatDateTime($service->registrationDate, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Next due date">{{ auth()->user()->formatDateTime($service->nextDueDate, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Recurring amount">{{ $service->recurringAmount }}</x-ui.detail-item>
            <x-ui.detail-item label="WHMCS service ID">#{{ $service->id }}</x-ui.detail-item>
        </x-ui.detail-list>
    </x-ui.card>

    <x-ui.card title="Manage this service" description="WHMCS remains the service system of record. Sign-in to WHMCS may be required.">
        <div class="flex flex-wrap gap-3">
            @if ($detailsUrl)
                <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" icon="open_in_new">Open service in WHMCS</x-ui.button>
            @endif
            @if ($cancellationUrl)
                <x-ui.button href="{{ $cancellationUrl }}" target="_blank" rel="noopener noreferrer" variant="secondary" icon="cancel">Request cancellation in WHMCS</x-ui.button>
            @endif
        </div>
        <p class="mt-4 text-body-sm text-on-surface-variant">Service credentials are not displayed in the portal. WHMCS may offer service configuration, upgrade requests, cancellation and control-panel access where supported by your product and module.</p>
    </x-ui.card>
</x-layouts::portal>
