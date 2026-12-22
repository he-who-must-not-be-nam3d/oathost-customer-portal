<x-layouts::portal :title="$storeProduct->name">
    <x-ui.page-header
        :title="$storeProduct->name"
        :description="'WHMCS product #'.$storeProduct->id.($storeProduct->description !== '' ? ' · '.$storeProduct->description : '')"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Hosting plans', 'url' => route('store.index')], ['label' => $storeProduct->name]]"
    />

    @if (count($storeProduct->configOptions) > 0 || count($storeProduct->customFields) > 0)
        <x-ui.card title="Available configuration" description="The options below are defined in WHMCS. Select their values during WHMCS checkout.">
            @if (count($storeProduct->configOptions) > 0)
                <h3 class="font-label text-title-md text-on-surface">Configurable options</h3>
                <ul class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($storeProduct->configOptions as $option)
                        <li class="rounded border border-outline-variant bg-surface-container-low p-3 text-body-sm">
                            <p class="font-label text-title-sm text-on-surface">
                                {{ $option['name'] }}
                                @if ($option['required'])
                                    <x-ui.badge tone="amber" class="ml-1">Required</x-ui.badge>
                                @endif
                            </p>
                            @if (count($option['choices']) > 0)
                                <p class="mt-1 text-on-surface-variant">{{ implode(', ', $option['choices']) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (count($storeProduct->customFields) > 0)
                <h3 class="mt-5 font-label text-title-md text-on-surface">Order form information</h3>
                <ul class="mt-2 space-y-2">
                    @foreach ($storeProduct->customFields as $field)
                        <li class="text-body-sm text-on-surface">
                            <span class="font-label">{{ $field['name'] }}</span>
                            @if ($field['required'])
                                <span class="text-on-surface-variant"> (required)</span>
                            @endif
                            @if ($field['description'] !== '')
                                <span class="text-on-surface-variant"> — {{ $field['description'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    @endif

    @php
        $prices = $storeProduct->pricesFor($currencyCode);
        $cycleOptions = collect($prices)->mapWithKeys(fn ($price) => [
            $price->billingCycle => $price->cycleLabel.' — '.$price->formattedAmount().($price->formattedSetupFee() !== '' ? ' (setup '.$price->formattedSetupFee().')' : ''),
        ])->all();
        $domainOptions = ['whmcs' => 'Choose or configure the domain during WHMCS checkout'];
        if (count($tlds) > 0 && ! $domainPricingError) {
            $domainOptions += [
                'register' => 'Register a new domain',
                'transfer' => 'Transfer a domain to WHMCS',
                'owndomain' => 'Use an existing domain',
            ];
        }
        $extensionOptions = collect($tlds)->mapWithKeys(fn ($tld) => [$tld->tld => $tld->tld])->all();
    @endphp

    <x-ui.card title="Review your selection" description="This step previews WHMCS catalog pricing. WHMCS confirms configurable options, taxes, domain pricing and the final total at checkout.">
        @if (count($prices) === 0)
            <p role="status" class="text-body-sm text-on-warning-container">No price is configured for your billing currency ({{ $currencyCode ?: 'unknown' }}). Choose this product in WHMCS to see current pricing.</p>
        @else
            <form method="POST" action="{{ route('store.review', $storeProduct->id) }}" class="flex flex-col gap-5">
                @csrf

                <x-form.select name="billing_cycle" label="Billing cycle" :options="$cycleOptions" required />

                <div class="flex flex-col gap-3">
                    <x-form.radio-group name="domain_option" legend="Domain option" :options="$domainOptions" selected="whmcs" />
                    @if (count($tlds) > 0 && ! $domainPricingError)
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-form.input name="sld" label="Domain label" type="text" maxlength="63" autocomplete="off" placeholder="example" />
                            <x-form.select name="tld" label="Extension" :options="$extensionOptions" placeholder="Choose an extension" />
                        </div>
                        <p class="font-label text-label-sm text-on-surface-variant">New registration and transfer extensions are validated against WHMCS TLD pricing. Final registration terms and price are confirmed in the WHMCS cart.</p>
                    @else
                        <p class="text-body-sm text-on-surface-variant">Domain options could not be loaded. You can choose a domain during WHMCS checkout.</p>
                    @endif
                </div>

                @if ($errors->any())
                    <x-ui.alert tone="danger">Check the selection fields above and try again.</x-ui.alert>
                @endif

                <x-ui.button type="submit" icon="receipt_long" class="w-fit">Review order</x-ui.button>
            </form>
        @endif
    </x-ui.card>
</x-layouts::portal>
