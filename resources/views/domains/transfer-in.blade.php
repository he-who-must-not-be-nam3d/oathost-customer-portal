<x-layouts::portal title="Transfer a domain to Oathost">
    <x-ui.page-header
        title="Transfer a domain to Oathost"
        description="Check whether WHMCS has transfer pricing configured for an extension, then continue through the existing secure checkout flow."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Domains', 'url' => route('domains.index')], ['label' => 'Transfer in']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('domains.index') }}" variant="secondary" icon="arrow_back">Back to domains</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($loadError)
        <x-ui.alert tone="danger">Transfer pricing could not be loaded from WHMCS. Try again later; no transfer eligibility has been confirmed.</x-ui.alert>
    @endif

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="flex flex-col gap-4 xl:col-span-2">
            <x-ui.card title="Check transfer support" description="This check verifies TLD pricing only. WHMCS confirms domain-level eligibility during checkout.">
                <form method="GET" action="{{ route('domains.transfer-in') }}" class="flex flex-col gap-4 sm:flex-row sm:items-end">
                    <x-form.input
                        name="domain"
                        label="Domain name"
                        type="text"
                        :value="$domainName"
                        maxlength="253"
                        placeholder="example.com"
                        autocomplete="url"
                        class="min-w-52 flex-1"
                    />
                    <x-ui.button type="submit" icon="search">Check TLD support</x-ui.button>
                </form>

                @if ($domainName !== '')
                    @if ($matchingTld?->canTransfer())
                        <x-ui.alert tone="success" class="mt-4">
                            WHMCS has transfer pricing configured for {{ $matchingTld->tld }}. This does not confirm that {{ $domainName }} is eligible; final eligibility is checked by WHMCS.
                        </x-ui.alert>
                        <div class="mt-4">
                            <h3 class="font-label text-title-sm text-on-surface">Transfer pricing for {{ $matchingTld->tld }}</h3>
                            <x-ui.table class="mt-2">
                                <x-ui.table.head>
                                    <x-ui.table.row>
                                        <x-ui.table.heading>Transfer term</x-ui.table.heading>
                                        <x-ui.table.heading align="right">Catalog price</x-ui.table.heading>
                                    </x-ui.table.row>
                                </x-ui.table.head>
                                <x-ui.table.body>
                                    @foreach ($matchingTld->transfer as $years => $amount)
                                        <x-ui.table.row>
                                            <x-ui.table.cell>{{ $years }} {{ (int) $years === 1 ? 'year' : 'years' }}</x-ui.table.cell>
                                            <x-ui.table.cell align="right" class="font-label">{{ $currencyCode ? $currencyCode.' ' : '' }}{{ $amount }}</x-ui.table.cell>
                                        </x-ui.table.row>
                                    @endforeach
                                </x-ui.table.body>
                            </x-ui.table>
                        </div>
                    @else
                        <x-ui.alert tone="warning" class="mt-4">
                            WHMCS did not return a transfer price for the extension in {{ $domainName }}. Transfer support may be unavailable for this TLD.
                        </x-ui.alert>
                    @endif
                @endif
            </x-ui.card>

            <x-ui.card title="Transfer authorization code" description="EPP / Auth codes are sensitive credentials.">
                <x-ui.alert tone="info">The portal does not collect, store or display an authorization code. WHMCS checkout or the registrar will request the code only if the selected TLD requires it.</x-ui.alert>
                <ul class="mt-4 flex flex-col gap-2 text-body-sm text-on-surface-variant">
                    <li class="flex gap-2"><x-ui.icon name="check_circle" :size="16" class="mt-0.5 shrink-0 text-success" />Confirm the current registrar permits transfer and the domain is unlocked when required.</li>
                    <li class="flex gap-2"><x-ui.icon name="check_circle" :size="16" class="mt-0.5 shrink-0 text-success" />Follow TLD-specific eligibility and registration-age rules in the WHMCS checkout.</li>
                    <li class="flex gap-2"><x-ui.icon name="check_circle" :size="16" class="mt-0.5 shrink-0 text-success" />Complete payment and approve any confirmation email from the losing registrar.</li>
                </ul>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-4">
            <x-ui.card title="Continue to WHMCS" description="Choose a product to start its supported domain-transfer checkout.">
                <p class="text-body-sm text-on-surface-variant">WHMCS confirms the final price, eligibility, available renewal term and authorization-code requirements before you place an order.</p>
                <x-ui.button href="{{ route('store.index') }}" icon="arrow_forward" icon-position="right" class="mt-4">Choose a product</x-ui.button>
            </x-ui.card>

            <x-ui.card title="Transfer-supported extensions" description="Extensions with a transfer price returned by WHMCS.">
                @if ($transferableTlds->isNotEmpty())
                    <div class="flex flex-wrap gap-2">
                        @foreach ($transferableTlds as $tld)
                            <x-ui.badge tone="blue">{{ $tld->tld }}</x-ui.badge>
                        @endforeach
                    </div>
                @else
                    <p class="text-body-sm text-on-surface-variant">No transfer-supported extensions were returned.</p>
                @endif
                <p class="mt-3 text-body-sm text-on-surface-variant">A listed extension is not a guarantee that a specific domain can transfer. Registrar and TLD rules apply.</p>
            </x-ui.card>
        </div>
    </div>
</x-layouts::portal>
