<x-layouts::portal title="Order a domain">
    @php
        $nameserverValues = array_pad($nameservers, 5, '');
    @endphp

    <x-ui.page-header
        title="Find a domain"
        description="Search domain availability, then add a registration or transfer to your cart."
        :breadcrumbs="[['label' => 'Store', 'url' => route('store.index')], ['label' => 'Order a domain']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('cart.index') }}" variant="secondary" icon="add_shopping_cart">View cart</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-form.error-summary />

    @if ($loadError)
        <x-ui.alert tone="danger">Domain pricing is temporarily unavailable. Please try again later.</x-ui.alert>
    @else
        <x-ui.card title="Search domain availability" description="Availability is checked with our domain registration provider. Pricing is shown in {{ $currencyCode ?: 'the default billing currency' }}.">
            <form method="POST" action="{{ route('domain-order.check') }}" class="flex flex-col gap-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_14rem]">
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
                    <x-form.select
                        name="domain_type"
                        label="Order type"
                        :options="['register' => 'Register new domain', 'transfer' => 'Transfer existing domain']"
                        :selected="$domainType"
                        required
                    />
                </div>
                <x-ui.button type="submit" icon="search" class="w-fit">Check domain</x-ui.button>
            </form>
        </x-ui.card>

        @if ($result !== null)
            <x-ui.card title="{{ $domainName }}" class="mt-5">
                @if ($result['can_order'] && count($result['prices']) > 0)
                    <x-ui.alert tone="success">{{ $result['message'] }}</x-ui.alert>

                    @php
                        $periodOptions = collect($result['prices'])->mapWithKeys(fn ($amount, $years) => [
                            $years => $years.' '.((int) $years === 1 ? 'year' : 'years').' — '.number_format((float) $amount, 2).' '.($currencyCode ?: ''),
                        ])->all();
                    @endphp

                    <form method="POST" action="{{ route('domain-order.add') }}" class="mt-5 flex flex-col gap-5">
                        @csrf
                        <input type="hidden" name="domain_name" value="{{ $domainName }}">
                        <input type="hidden" name="domain_type" value="{{ $domainType }}">

                        <x-form.select
                            name="regperiod"
                            label="Registration term"
                            :options="$periodOptions"
                            required
                        />

                        @if ($domainType === 'transfer')
                            <x-form.input
                                name="epp_code"
                                label="Transfer authorization code"
                                type="password"
                                maxlength="255"
                                autocomplete="off"
                                hint="Get this code from your current registrar."
                                required
                            />
                        @endif

                        <fieldset class="grid gap-4 sm:grid-cols-2">
                            <legend class="mb-1 font-headline text-title-md text-on-surface">Nameservers <span class="font-body text-body-sm text-on-surface-variant">(optional)</span></legend>
                            <x-form.input name="ns1" label="Nameserver 1" type="text" maxlength="253" :value="$nameserverValues[0]" placeholder="ns1.example.com" />
                            <x-form.input name="ns2" label="Nameserver 2" type="text" maxlength="253" :value="$nameserverValues[1]" placeholder="ns2.example.com" />
                            <x-form.input name="ns3" label="Nameserver 3" type="text" maxlength="253" :value="$nameserverValues[2]" placeholder="Optional" />
                            <x-form.input name="ns4" label="Nameserver 4" type="text" maxlength="253" :value="$nameserverValues[3]" placeholder="Optional" />
                            <x-form.input name="ns5" label="Nameserver 5" type="text" maxlength="253" :value="$nameserverValues[4]" placeholder="Optional" />
                            <p class="text-body-sm text-on-surface-variant sm:col-span-2">Leave every field blank to use the provider's default nameservers. A custom set applies to every domain in this order.</p>
                        </fieldset>

                        <x-ui.button type="submit" icon="add_shopping_cart" class="w-fit">Add domain to cart</x-ui.button>
                    </form>
                @else
                    <x-ui.alert tone="warning">{{ $result['message'] }}</x-ui.alert>
                @endif
            </x-ui.card>
        @endif
    @endif
</x-layouts::portal>
