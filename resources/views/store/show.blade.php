<x-layouts::portal :title="$storeProduct->name">
    <x-ui.page-header
        :title="$storeProduct->name"
        :description="$storeProduct->description !== '' ? $storeProduct->description : 'Configure your hosting plan and add it to the cart.'"
        :breadcrumbs="[['label' => 'Hosting plans', 'url' => route('store.index')], ['label' => $storeProduct->name]]"
    />

    @php
        $prices = $storeProduct->purchasePricesFor($currencyCode);
        $cycleOptions = collect($prices)->mapWithKeys(fn ($price) => [
            $price->billingCycle => $price->cycleLabel.' — '.$price->formattedAmount().($price->formattedSetupFee() !== '' ? ' (setup '.$price->formattedSetupFee().')' : ''),
        ])->all();
    @endphp

    <x-ui.card title="Configure your plan" description="Prices are shown in {{ $currencyCode ?: 'your billing currency' }}. Taxes and the final total are confirmed when your order is placed.">
        @if (count($prices) === 0)
            <p role="status" class="text-body-sm text-on-warning-container">
                @if ($storeProduct->isSharedHosting())
                    No annual price is configured for your billing currency ({{ $currencyCode ?: 'unknown' }}). Contact support to complete this order.
                @else
                    No price is configured for your billing currency ({{ $currencyCode ?: 'unknown' }}). Contact support to complete this order.
                @endif
            </p>
        @else
            <form
                method="POST"
                action="{{ route('cart.store', $storeProduct->id) }}"
                data-domain-availability-form
                data-domain-mode="hosting"
                data-domain-availability-url="{{ route('store.domain-availability') }}"
                class="flex flex-col gap-5"
            >
                @csrf

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.select
                        name="billing_cycle"
                        label="Billing cycle"
                        :options="$cycleOptions"
                        :selected="$storeProduct->isSharedHosting() ? 'annually' : null"
                        :hint="$storeProduct->isSharedHosting() ? 'Shared hosting is billed annually.' : null"
                        required
                    />
                    <x-form.input name="quantity" label="Quantity" type="number" min="1" max="10" value="1" required />
                </div>

                <div class="flex flex-col gap-3">
                    <input type="hidden" name="domain_option" value="" data-domain-option>
                    <x-form.input
                        name="domain_name"
                        label="Domain name"
                        type="text"
                        maxlength="253"
                        autocomplete="off"
                        placeholder="example.com"
                        hint="Every hosting plan needs a domain. Use an existing registered domain, register a new one, or transfer it to Oathost."
                        data-domain-name
                        required
                    />

                    <p data-domain-status role="status" aria-live="polite" class="min-h-5 text-body-sm text-on-surface-variant">
                        Enter a domain name to check its registration status.
                    </p>

                    <button
                        type="button"
                        data-domain-transfer-button
                        hidden
                        class="w-fit rounded border border-outline-variant px-4 py-2 font-label text-label-lg text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >Transfer this domain to Oathost</button>

                    <fieldset data-domain-epp-fields hidden class="flex flex-col gap-3 rounded border border-outline-variant bg-surface-container-low p-4">
                        <legend class="px-1 font-label text-label-lg text-on-surface">Transfer authorization</legend>
                        <p class="text-body-sm text-on-surface-variant">Enter the EPP/Auth code from your current registrar to transfer this domain with the hosting plan.</p>
                        <x-form.input
                            name="epp_code"
                            label="EPP/Auth code"
                            type="password"
                            maxlength="255"
                            autocomplete="off"
                            hint="The code is sent securely with your order after checkout."
                            data-domain-epp
                        />
                    </fieldset>

                    @if (count($tlds) === 0 || $domainPricingError)
                        <x-ui.alert tone="warning">Domain registration and transfer pricing is unavailable. You can still add hosting with a valid existing registered domain.</x-ui.alert>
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
                    <x-ui.button type="submit" icon="add_shopping_cart" class="w-fit" data-domain-submit disabled>Add to cart</x-ui.button>
                    <x-ui.button href="{{ route('cart.index') }}" variant="secondary" icon="receipt_long" class="w-fit">View cart</x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.card>
</x-layouts::portal>
