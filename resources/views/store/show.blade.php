<x-layouts::portal :title="$storeProduct->name">
    <x-ui.page-header
        :title="$storeProduct->name"
        :description="$storeProduct->description !== '' ? $storeProduct->description : 'Configure your hosting plan and add it to the cart.'"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Hosting plans', 'url' => route('store.index')], ['label' => $storeProduct->name]]"
    />

    @php
        $prices = $storeProduct->pricesFor($currencyCode);
        $cycleOptions = collect($prices)->mapWithKeys(fn ($price) => [
            $price->billingCycle => $price->cycleLabel.' — '.$price->formattedAmount().($price->formattedSetupFee() !== '' ? ' (setup '.$price->formattedSetupFee().')' : ''),
        ])->all();
        $domainOptions = ['none' => 'No domain'];
        if (count($tlds) > 0 && ! $domainPricingError) {
            $domainOptions += [
                'register' => 'Register a new domain',
                'transfer' => 'Transfer a domain',
            ];
        }
        $domainOptions['owndomain'] = 'Use an existing domain';
    @endphp

    <x-ui.card title="Configure your plan" description="Prices are shown in {{ $currencyCode ?: 'your billing currency' }}. Taxes and the final total are confirmed when your order is placed.">
        @if (count($prices) === 0)
            <p role="status" class="text-body-sm text-on-warning-container">No price is configured for your billing currency ({{ $currencyCode ?: 'unknown' }}). Contact support to complete this order.</p>
        @else
            <form method="POST" action="{{ route('cart.store', $storeProduct->id) }}" class="flex flex-col gap-5">
                @csrf

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.select name="billing_cycle" label="Billing cycle" :options="$cycleOptions" required />
                    <x-form.input name="quantity" label="Quantity" type="number" min="1" max="10" value="1" required />
                </div>

                <div class="flex flex-col gap-3">
                    <x-form.radio-group name="domain_option" legend="Domain" :options="$domainOptions" selected="none" />

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.input
                            name="domain_name"
                            label="Domain name"
                            type="text"
                            maxlength="253"
                            autocomplete="off"
                            placeholder="example.com"
                            hint="Enter the full domain name, including the extension."
                        />
                        <x-form.input
                            name="epp_code"
                            label="Transfer authorization code"
                            type="password"
                            maxlength="255"
                            autocomplete="off"
                            hint="Only required when transferring a domain. Kept in your cart only until checkout."
                        />
                    </div>

                    @if (count($tlds) === 0 || $domainPricingError)
                        <p class="text-body-sm text-on-surface-variant">Domain registration and transfer pricing is unavailable right now. You can still use an existing domain.</p>
                    @endif
                </div>

                @if (count($storeProduct->configOptions) > 0)
                    <fieldset class="flex flex-col gap-4">
                        <legend class="font-headline text-title-md text-on-surface">Plan options</legend>

                        @foreach ($storeProduct->configOptions as $option)
                            @if (count($option['choices']) > 0)
                                <x-form.select
                                    :name="'config_options['.$option['id'].']'"
                                    :label="$option['name']"
                                    :options="collect($option['choices'])->mapWithKeys(fn ($choice) => [$choice['id'] => $choice['name']])->all()"
                                    placeholder="Select an option"
                                    :required="$option['required']"
                                />
                            @else
                                <x-form.input
                                    :name="'config_options['.$option['id'].']'"
                                    :label="$option['name']"
                                    type="text"
                                    maxlength="500"
                                    :required="$option['required']"
                                />
                            @endif
                        @endforeach
                    </fieldset>
                @endif

                @if (count($storeProduct->customFields) > 0)
                    <fieldset class="flex flex-col gap-4">
                        <legend class="font-headline text-title-md text-on-surface">Order information</legend>

                        @foreach ($storeProduct->customFields as $field)
                            <x-form.textarea
                                :name="'custom_fields['.$field['id'].']'"
                                :label="$field['name']"
                                :hint="$field['description']"
                                :required="$field['required']"
                                rows="3"
                            />
                        @endforeach
                    </fieldset>
                @endif

                <x-form.error-summary />

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button type="submit" icon="add_shopping_cart" class="w-fit">Add to cart</x-ui.button>
                    <x-ui.button href="{{ route('cart.index') }}" variant="secondary" icon="receipt_long" class="w-fit">View cart</x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.card>
</x-layouts::portal>
