<x-layouts::portal title="Hosting store">
    <x-ui.page-header
        title="Hosting plans"
        description="Browse hosting plans and add your selection to the cart. Taxes and final totals are confirmed when your order is placed."
        :breadcrumbs="[['label' => 'Hosting plans']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('domain-order.show') }}" variant="secondary" icon="language">Order a domain</x-ui.button>
            <x-ui.button href="{{ route('cart.index') }}" icon="add_shopping_cart">View cart</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($loadError)
        <x-ui.alert tone="danger">The product catalog is temporarily unavailable. Please try again later.</x-ui.alert>
    @elseif (count($products) === 0)
        <x-ui.empty-state title="No products available" description="No hosting plans are available right now." icon="add_shopping_cart" />
    @else
        <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($products as $product)
                @php($prices = $product->purchasePricesFor($currencyCode))
                <x-ui.card class="flex h-full flex-col">
                    <div>
                        <p class="font-label text-label-md uppercase tracking-wide text-on-surface-variant">{{ ucfirst($product->type) }}</p>
                        <h2 class="mt-1 font-headline text-title-lg text-on-surface">{{ $product->name }}</h2>
                        @if ($product->description !== '')
                            <p class="mt-2 text-body-sm text-on-surface-variant">{{ $product->description }}</p>
                        @endif
                    </div>

                    @if (count($prices) > 0)
                        <ul class="mt-4 flex flex-1 flex-col gap-2 text-body-sm">
                            @foreach ($prices as $price)
                                <li class="flex items-center justify-between gap-3">
                                    <span class="text-on-surface-variant">{{ $price->cycleLabel }}</span>
                                    <span class="text-right font-label text-title-sm text-on-surface">{{ $price->formattedAmount() }}@if ($price->formattedSetupFee() !== '')<span class="block text-label-sm font-normal text-on-surface-variant">+ setup {{ $price->formattedSetupFee() }}</span>@endif</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-4 flex-1 text-body-sm text-on-warning-container">
                            @if ($product->isSharedHosting())
                                Annual pricing for your billing currency ({{ $currencyCode ?: 'unknown' }}) is not configured. Contact support for help.
                            @else
                                Pricing for your billing currency ({{ $currencyCode ?: 'unknown' }}) is not available here. Contact support if you need help with pricing.
                            @endif
                        </p>
                    @endif

                    <x-ui.button href="{{ route('store.show', $product->id) }}" class="mt-5 w-fit" icon="arrow_forward" icon-position="right">View plan</x-ui.button>
                </x-ui.card>
            @endforeach
        </div>
    @endif
</x-layouts::portal>
