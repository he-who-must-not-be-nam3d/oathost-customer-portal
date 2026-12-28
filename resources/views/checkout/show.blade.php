<x-layouts::portal title="Checkout">
    <x-ui.page-header
        title="Checkout"
        description="Confirm your order. No payment is taken on this page; you will receive an invoice for payment after placing the order."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Cart', 'url' => route('cart.index')], ['label' => 'Checkout']]"
    />

    <x-form.error-summary class="mb-5" />

    @if ($hasErrors)
        <x-ui.alert tone="warning" class="mb-5">
            Some cart items need attention before you can place the order.
            <x-ui.button href="{{ route('cart.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Review cart</x-ui.button>
        </x-ui.alert>
    @endif

    <x-ui.card title="Order summary">
        <div class="flex flex-col divide-y divide-outline-variant">
            @foreach ($items as $item)
                <div class="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <div class="min-w-0">
                        <p class="font-label text-title-sm text-on-surface">
                            @if ($item['type'] === 'domain')
                                {{ $item['selection']['domain_name'] }}
                            @else
                                {{ $item['product']?->name ?? 'Product unavailable' }}
                            @endif
                            @if ($item['type'] === 'product' && $item['selection'])
                                <span class="font-normal text-on-surface-variant">× {{ $item['selection']['quantity'] }}</span>
                            @endif
                        </p>
                        <p class="mt-0.5 text-body-sm text-on-surface-variant">
                            @if ($item['type'] === 'domain')
                                {{ $item['selection']['domain_type'] === 'register' ? 'Registration' : 'Transfer' }} · {{ $item['selection']['regperiod'] }} {{ (int) $item['selection']['regperiod'] === 1 ? 'year' : 'years' }}
                            @elseif ($item['selection'])
                                {{ $item['price']?->cycleLabel ?? $item['selection']['billing_cycle'] }}
                                @if ($item['selection']['domain_name'])
                                    · {{ $item['selection']['domain_name'] }}
                                    @switch($item['selection']['domain_type'])
                                        @case('register')
                                            (registration, {{ $item['selection']['regperiod'] }} {{ (int) $item['selection']['regperiod'] === 1 ? 'year' : 'years' }})
                                            @break
                                        @case('transfer')
                                            (transfer, {{ $item['selection']['regperiod'] }} {{ (int) $item['selection']['regperiod'] === 1 ? 'year' : 'years' }})
                                            @break
                                        @case('owndomain')
                                            (existing domain)
                                            @break
                                    @endswitch
                                @endif
                            @else
                                {{ $item['line']['billing_cycle'] ?? 'Unavailable' }}
                            @endif
                        </p>
                        @if ($item['error'] !== null)
                            <p class="mt-1 text-body-sm text-error">{{ $item['error'] }}</p>
                        @endif
                    </div>
                    <p class="font-label text-title-sm text-on-surface">
                        @if ($item['type'] === 'domain')
                            {{ $item['domain_price'] !== null ? number_format((float) $item['domain_price'], 2).' '.$currencyCode : '—' }}
                        @else
                            {{ $item['price']?->formattedAmount() ?? '—' }}
                        @endif
                        @if ($item['price'] && $item['price']->formattedSetupFee() !== '')
                            <span class="block text-label-sm font-normal text-on-surface-variant">+ setup {{ $item['price']->formattedSetupFee() }}</span>
                        @endif
                    </p>
                </div>
            @endforeach
        </div>

        <p class="mt-4 text-body-sm text-on-surface-variant">Taxes, configured option charges and any domain fees are confirmed when your order is placed.</p>
    </x-ui.card>

    @if (count($nameservers) > 0)
        <x-ui.card title="Nameservers" class="mt-5">
            <p class="text-body-sm text-on-surface-variant">These nameservers will be applied to every domain in this order:</p>
            <ul class="mt-2 list-inside list-disc text-body-sm text-on-surface">
                @foreach ($nameservers as $nameserver)
                    <li>{{ $nameserver }}</li>
                @endforeach
            </ul>
        </x-ui.card>
    @else
        <x-ui.card title="Nameservers" class="mt-5">
            <p class="text-body-sm text-on-surface-variant">No custom nameservers provided. Provider default nameservers will be used.</p>
        </x-ui.card>
    @endif

    <x-ui.card title="Payment" class="mt-5">
        @if (count($methods) === 0)
            <x-ui.alert tone="warning">
                No payment method is currently available for your account. Contact support before placing an order.
            </x-ui.alert>
        @else
            <p class="text-body-sm text-on-surface-variant">Your order will be created with <span class="font-label text-on-surface">{{ $methods[0]->displayName }}</span> as the initial payment method. You can choose another available method when paying your invoice.</p>
        @endif

        @if ($hasErrors || count($methods) === 0)
            <x-ui.button href="{{ route('cart.index') }}" variant="secondary" icon="arrow_back" class="mt-4 w-fit">Back to cart</x-ui.button>
        @else
            <form method="POST" action="{{ route('checkout.store') }}" class="mt-4">
                @csrf
                <x-ui.button type="submit" icon="check_circle" class="w-fit">Place order</x-ui.button>
            </form>
        @endif
    </x-ui.card>
</x-layouts::portal>
