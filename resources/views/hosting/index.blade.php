<x-layouts::portal title="Hosting services">
    <x-ui.page-header
    title="Hosting services"
    description="View and manage the services associated with your account."
    :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Hosting services']]"
>
    <x-slot:actions>
        <x-ui.button href="{{ route('store.index') }}" icon="add">Order hosting</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

    @if ($loadError)
        <x-ui.alert tone="danger">We could not load your hosting services right now. Please try again later.</x-ui.alert>
    @elseif (count($services) === 0)
        <x-ui.empty-state title="No hosting services yet" description="Your hosting services will appear here after they are added to your account." icon="devices">
    <x-slot:actions>
        <x-ui.button href="{{ route('store.index') }}" icon="add">Order hosting</x-ui.button>
    </x-slot:actions>
</x-ui.empty-state>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($services as $service)
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="font-headline text-title-lg text-on-surface">{{ $service->productName }}</h2>
                            <p class="mt-1 flex items-center gap-1.5 text-body-sm text-on-surface-variant">
                                <x-ui.icon name="language" :size="16" />
                                {{ $service->domain ?: 'No domain assigned' }}
                            </p>
                        </div>
                        <x-ui.badge :tone="strtolower($service->status) === 'active' ? 'green' : (strtolower($service->status) === 'suspended' ? 'amber' : 'slate')" dot>
                            {{ $service->status }}
                        </x-ui.badge>
                    </div>
                    <x-ui.detail-list gap="compact" class="mt-4 text-body-sm">
                        <x-ui.detail-item label="Billing cycle" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">{{ $service->billingCycle ?: '—' }}</x-ui.detail-item>
                        <x-ui.detail-item label="Next due" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">{{ auth()->user()->formatDateTime($service->nextDueDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Recurring amount" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">{{ $service->recurringAmount }}</x-ui.detail-item>
                        <x-ui.detail-item label="Service ID" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">#{{ $service->id }}</x-ui.detail-item>
                    </x-ui.detail-list>
                    <x-ui.button href="{{ route('hosting.show', $service->id) }}" variant="secondary" icon="arrow_forward" icon-position="right" class="mt-4">View service</x-ui.button>
                </x-ui.card>
            @endforeach
        </div>
    @endif
</x-layouts::portal>
