<x-layouts::portal title="Review order">
    <x-ui.page-header
        title="Review before checkout"
        description="Order review"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Hosting plans', 'url' => route('store.index')], ['label' => $storeProduct->name, 'url' => route('store.show', $storeProduct->id)], ['label' => 'Review order']]"
    />

    <x-ui.card title="Your selection" description="No order has been submitted yet.">
        <x-ui.detail-list>
            <x-ui.detail-item label="Product" value-class="font-label text-title-md text-on-surface">{{ $storeProduct->name }}</x-ui.detail-item>
            <x-ui.detail-item label="Billing cycle">{{ $selectedPrice->cycleLabel }}</x-ui.detail-item>
            <x-ui.detail-item label="Catalog price" value-class="font-label text-title-md text-on-surface">{{ $selectedPrice->formattedAmount() }}@if ($selectedPrice->formattedSetupFee() !== '') <span class="text-label-md font-normal text-on-surface-variant">plus setup {{ $selectedPrice->formattedSetupFee() }}</span>@endif</x-ui.detail-item>
            <x-ui.detail-item label="Domain">
                @if ($domainName)
                    {{ $domainName }} — {{ match ($domainOption) { 'register' => 'new registration', 'transfer' => 'transfer', default => 'existing domain' } }}
                @else
                    Choose during WHMCS checkout
                @endif
            </x-ui.detail-item>
        </x-ui.detail-list>

        <div class="mt-5 rounded border border-outline-variant bg-surface-container-low p-4">
            <p class="text-body-sm text-on-surface-variant">WHMCS will confirm product options, domain availability, taxes, payment instructions and the final total before placing the order. Sign-in to WHMCS may be required.</p>
        </div>

        @if ($checkoutUrl)
            <x-ui.button href="{{ $checkoutUrl }}" target="_blank" rel="noopener noreferrer" icon="open_in_new" class="mt-5 w-fit">Continue to WHMCS checkout</x-ui.button>
        @else
            <x-ui.alert tone="warning" class="mt-5">WHMCS checkout is not configured for this portal. Contact support before ordering.</x-ui.alert>
        @endif
    </x-ui.card>
</x-layouts::portal>
