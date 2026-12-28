<x-layouts::portal title="Cart">
    @php
        $hasDomainOrder = collect($items)->contains(fn (array $item): bool => $item['type'] === 'domain'
            || in_array($item['selection']['domain_type'] ?? null, ['register', 'transfer', 'owndomain'], true));
        $nameserverValues = array_pad($nameservers, 5, '');
    @endphp

    <x-ui.page-header
        title="Your cart"
        description="Review your items before checkout. Final taxes and totals are confirmed when your order is placed."
        :breadcrumbs="[['label' => 'Store', 'url' => route('store.index')], ['label' => 'Cart']]"
    />

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-5">{{ session('status') }}</x-ui.alert>
    @endif

    <x-form.error-summary class="mb-5" />

    @if (count($items) === 0)
        <x-ui.empty-state
            title="Your cart is empty"
            description="Browse hosting plans or check a domain name to start an order."
            icon="add_shopping_cart"
        >
            <div class="flex flex-wrap justify-center gap-3">
                <x-ui.button href="{{ route('store.index') }}" icon="add_shopping_cart">Browse hosting plans</x-ui.button>
                <x-ui.button href="{{ route('domain-order.show') }}" variant="secondary" icon="language">Order a domain</x-ui.button>
            </div>
        </x-ui.empty-state>
    @else
        <div class="flex flex-col gap-4">
            @foreach ($items as $item)
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="font-headline text-title-md text-on-surface">
                                @if ($item['type'] === 'domain')
                                    {{ $item['selection']['domain_name'] }}
                                @elseif ($item['product'])
                                    {{ $item['product']->name }}
                                @else
                                    Product unavailable
                                @endif
                            </h2>
                            <p class="mt-1 text-body-sm text-on-surface-variant">
                                @if ($item['type'] === 'domain')
                                    {{ $item['selection']['domain_type'] === 'register' ? 'Domain registration' : 'Domain transfer' }} · {{ $item['selection']['regperiod'] }} {{ (int) $item['selection']['regperiod'] === 1 ? 'year' : 'years' }}
                                @elseif ($item['selection'])
                                    {{ $item['price']?->cycleLabel ?? $item['selection']['billing_cycle'] }}
                                    · Quantity {{ $item['selection']['quantity'] }}
                                @else
                                    Quantity {{ $item['line']['quantity'] ?? 1 }}
                                @endif
                            </p>
                        </div>

                        @if ($item['error'] === null && $item['type'] === 'domain' && $item['domain_price'] !== null)
                            <div class="text-right">
                                <p class="font-label text-title-md text-on-surface">{{ number_format((float) $item['domain_price'], 2) }} {{ $currencyCode }}</p>
                            </div>
                        @elseif ($item['error'] === null && $item['price'])
                            <div class="text-right">
                                <p class="font-label text-title-md text-on-surface">{{ $item['price']->formattedAmount() }}</p>
                                @if ($item['price']->formattedSetupFee() !== '')
                                    <p class="text-label-sm text-on-surface-variant">+ setup {{ $item['price']->formattedSetupFee() }}</p>
                                @endif
                            </div>
                        @endif
                    </div>

                    @if ($item['error'] !== null)
                        <x-ui.alert tone="danger" class="mt-4">{{ $item['error'] }}</x-ui.alert>
                    @elseif ($item['type'] === 'domain')
                        @if ($item['selection']['domain_type'] === 'transfer')
                            <p class="mt-3 text-body-sm text-on-surface-variant">Transfer authorization code is stored in this session until checkout and is never displayed.</p>
                        @endif
                    @elseif ($item['selection'] !== null)
                        @php
                            $selection = $item['selection'];
                            $product = $item['product'];
                        @endphp

                        <dl class="mt-4 grid gap-3 text-body-sm sm:grid-cols-2">
                            <div>
                                <dt class="font-label text-label-md text-on-surface-variant">Domain</dt>
                                <dd class="mt-0.5 text-on-surface">
                                    @switch($selection['domain_option'])
                                        @case('register')
                                            New registration: {{ $selection['domain_name'] }} ({{ $selection['regperiod'] }} {{ (int) $selection['regperiod'] === 1 ? 'year' : 'years' }})
                                            @if ($item['domain_price'] !== null)
                                                <span class="block text-label-sm text-on-surface-variant">+ {{ $item['domain_price'] }}</span>
                                            @endif
                                            @break
                                        @case('transfer')
                                            Transfer: {{ $selection['domain_name'] }} ({{ $selection['regperiod'] }} {{ (int) $selection['regperiod'] === 1 ? 'year' : 'years' }})
                                            @if ($item['domain_price'] !== null)
                                                <span class="block text-label-sm text-on-surface-variant">+ {{ $item['domain_price'] }}</span>
                                            @endif
                                            @break
                                        @case('owndomain')
                                            Existing domain: {{ $selection['domain_name'] }}
                                            @break
                                        @default
                                            No domain
                                    @endswitch
                                </dd>
                            </div>

                            @foreach ($product->configOptions as $option)
                                @php
                                    $optionId = (int) $option['id'];
                                    $value = $selection['config_options'][$optionId] ?? null;
                                @endphp
                                @if ($value !== null && $value !== '')
                                    <div>
                                        <dt class="font-label text-label-md text-on-surface-variant">{{ $option['name'] }}</dt>
                                        <dd class="mt-0.5 text-on-surface">
                                            {{ collect($option['choices'])->firstWhere('id', (int) $value)['name'] ?? $value }}
                                        </dd>
                                    </div>
                                @endif
                            @endforeach

                            @foreach ($product->customFields as $field)
                                @php
                                    $fieldId = (int) $field['id'];
                                    $value = $selection['custom_fields'][$fieldId] ?? null;
                                @endphp
                                @if ($value !== null && $value !== '')
                                    <div>
                                        <dt class="font-label text-label-md text-on-surface-variant">{{ $field['name'] }}</dt>
                                        <dd class="mt-0.5 whitespace-pre-line text-on-surface">{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    @endif

                    <form method="POST" action="{{ route('cart.destroy', $item['line']['line_id']) }}" class="mt-4">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="secondary" size="sm" icon="delete">Remove</x-ui.button>
                    </form>
                </x-ui.card>
            @endforeach
        </div>

        @if ($hasDomainOrder)
            <x-ui.card title="Nameservers for this order" description="Leave all fields blank to use the provider's default nameservers. One custom set applies to every domain in this order." class="mt-5">
                <form method="POST" action="{{ route('cart.nameservers.update') }}" class="flex flex-col gap-4">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (range(1, 5) as $index)
                            <x-form.input
                                :name="'ns'.$index"
                                :label="'Nameserver '.$index"
                                type="text"
                                maxlength="253"
                                :value="$nameserverValues[$index - 1]"
                                :placeholder="$index <= 2 ? 'ns'.$index.'.example.com' : 'Optional'"
                            />
                        @endforeach
                    </div>
                    <x-ui.button type="submit" variant="secondary" class="w-fit">Save nameservers</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-3">
                <x-ui.button href="{{ route('store.index') }}" variant="secondary" icon="arrow_back">Browse hosting</x-ui.button>
                <x-ui.button href="{{ route('domain-order.show') }}" variant="secondary" icon="language">Order a domain</x-ui.button>
            </div>

            @if (! $hasErrors)
                <form method="POST" action="{{ route('checkout.store') }}">
                    @csrf
                    <x-ui.button type="submit" icon="arrow_forward" icon-position="right" loading-label="Preparing invoice…">{{ auth()->check() ? 'Continue to invoice' : 'Sign up to continue' }}</x-ui.button>
                </form>
            @else
                <p class="text-body-sm text-on-warning-container">Remove or update highlighted items before checkout.</p>
            @endif
        </div>
    @endif
</x-layouts::portal>
