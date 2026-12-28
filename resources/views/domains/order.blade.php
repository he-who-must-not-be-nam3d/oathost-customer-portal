<x-layouts::portal :title="$domainType === 'transfer' ? 'Transfer a domain' : 'Order a domain'">
    <x-ui.page-header
        :title="$domainType === 'transfer' ? 'Transfer your domain' : 'Find a domain'"
        :description="$domainType === 'transfer' ? 'Move an existing domain to Oathost using its transfer authorization code.' : 'Search domain availability and add an available one-year registration to your cart.'"
        :breadcrumbs="[['label' => 'Store', 'url' => route('store.index')], ['label' => $domainType === 'transfer' ? 'Transfer a domain' : 'Order a domain']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('cart.index') }}" variant="secondary" icon="add_shopping_cart">View cart</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-form.error-summary />

    @if ($loadError)
        <x-ui.alert tone="danger">Domain pricing is temporarily unavailable. Please try again later.</x-ui.alert>
    @elseif ($domainType === 'transfer')
        <x-ui.card title="Transfer an existing domain" description="Unlock the domain with your current registrar and obtain its EPP/Auth code before continuing.">
            @if ($transferPrice !== null)
                <p class="mb-4 text-body-sm text-on-surface-variant">One-year transfer price: {{ number_format((float) $transferPrice, 2) }} {{ $currencyCode }}</p>
            @endif

            <form
                method="POST"
                action="{{ route('domain-order.add') }}"
                data-domain-availability-form
                data-domain-mode="transfer"
                data-domain-availability-url="{{ route('store.domain-availability') }}"
                class="flex flex-col gap-4"
            >
                @csrf
                <input type="hidden" name="domain_option" value="transfer" data-domain-option>
                <x-form.input
                    name="domain_name"
                    label="Domain name to transfer"
                    type="text"
                    maxlength="253"
                    autocomplete="off"
                    placeholder="example.com"
                    :value="$domainName"
                    data-domain-name
                    required
                />
                <p data-domain-status role="status" aria-live="polite" class="min-h-5 text-body-sm text-on-surface-variant">Enter the domain to check transfer eligibility.</p>
                <fieldset data-domain-epp-fields hidden class="flex flex-col gap-3">
                    <x-form.input
                        name="epp_code"
                        label="Transfer authorization code"
                        type="password"
                        maxlength="255"
                        autocomplete="off"
                        hint="Request this code from your current registrar."
                        data-domain-epp
                    />
                </fieldset>
                <p class="text-body-sm text-on-surface-variant">Transfers include a one-year extension. Nameservers can be reviewed in the cart.</p>
                <x-ui.button type="submit" icon="add_shopping_cart" class="w-fit" data-domain-submit disabled>Add transfer to cart</x-ui.button>
            </form>
        </x-ui.card>
    @else
        <x-ui.card title="Search domain availability" description="Availability is checked with our domain registration provider. Registration is one year; the price is shown in {{ $currencyCode ?: 'the default billing currency' }}.">
            <form method="POST" action="{{ route('domain-order.check') }}" class="flex flex-col gap-4">
                @csrf
                <input type="hidden" name="domain_type" value="register">
                <x-form.input
                    name="domain_name"
                    label="Domain name"
                    type="text"
                    maxlength="253"
                    autocomplete="off"
                    placeholder="example.com"
                    :value="$domainName"
                    required
                />
                <x-ui.button type="submit" icon="search" class="w-fit">Search domain</x-ui.button>
            </form>
        </x-ui.card>

        @if ($result !== null && ! $result['can_order'])
            <x-ui.card title="{{ $domainName }}" class="mt-5">
                <x-ui.alert tone="warning">{{ $result['message'] }}</x-ui.alert>
                @if ($result['available'] === false && ($result['transfer_available'] ?? false))
                    <x-ui.button
                        href="{{ route('domain-order.show', ['domain_name' => $domainName, 'domain_type' => 'transfer']) }}"
                        variant="secondary"
                        icon="arrow_forward"
                        class="mt-4 w-fit"
                    >Transfer this domain instead</x-ui.button>
                @endif
            </x-ui.card>
        @endif
    @endif
</x-layouts::portal>
