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

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-5">{{ session('status') }}</x-ui.alert>
    @endif

    <x-ui.card title="Service details" description="Your service and billing information.">
        <x-ui.detail-list>
            <x-ui.detail-item label="Product">{{ $service->productName }}</x-ui.detail-item>
            <x-ui.detail-item label="Category">{{ $service->category() }}</x-ui.detail-item>
            <x-ui.detail-item label="Associated domain">{{ $service->domain ?: '—' }}</x-ui.detail-item>
            <x-ui.detail-item label="Status">{{ $service->status }}</x-ui.detail-item>
            <x-ui.detail-item label="Billing cycle">{{ $service->billingCycle ?: '—' }}</x-ui.detail-item>
            <x-ui.detail-item label="Registration date">{{ auth()->user()->formatDateTime($service->registrationDate, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Next due date">{{ auth()->user()->formatDateTime($service->nextDueDate, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Recurring amount">{{ $service->recurringAmount }}</x-ui.detail-item>
            <x-ui.detail-item label="Service ID">#{{ $service->id }}</x-ui.detail-item>
        </x-ui.detail-list>
    </x-ui.card>

    @php
        $serviceLabel = $service->productName.($service->domain ? ' ('.$service->domain.')' : '');
        $changeUrl = route('support.tickets.create', [
            'subject' => 'Service change request: '.$service->productName,
            'message' => "Hello,\n\nI would like to request a change or upgrade for my service: ".$serviceLabel.".\n\nRequested change:\n",
        ]);
        $cancelUrl = route('support.tickets.create', [
            'subject' => 'Cancellation request: '.$service->productName,
            'message' => "Hello,\n\nI would like to request cancellation of my service: ".$serviceLabel.".\n\nPlease confirm the cancellation date and any applicable terms.\n",
        ]);
    @endphp

    <x-ui.card title="Manage this service" description="Contact our support team to request changes, upgrades or cancellation." class="mt-5">
        <div class="flex flex-wrap gap-3">
            <x-ui.button :href="$changeUrl" icon="sync">Request a change or upgrade</x-ui.button>
            <x-ui.button :href="$cancelUrl" variant="secondary" icon="cancel">Request cancellation</x-ui.button>
            <x-ui.button href="{{ route('support.tickets.index') }}" variant="ghost" icon="support_agent">View support tickets</x-ui.button>
        </div>
        <p class="mt-4 text-body-sm text-on-surface-variant">Service credentials are not displayed in the portal. Our support team can help with configuration, upgrades, cancellation and control-panel access for your plan.</p>
    </x-ui.card>
</x-layouts::portal>
