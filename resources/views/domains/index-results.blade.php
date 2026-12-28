@if ($loadError)
    <div class="relative">
        <x-ui.alert tone="danger">We could not load your domains right now. Please try again later.</x-ui.alert>
        <x-ui.loading.overlay class="rounded-md" size="md" label="Refreshing domains" data-async-filter-overlay style="display: none" />
    </div>
@elseif ($domains->isEmpty())
    <div class="relative">
        @if ($summary['total'] === 0)
            <x-ui.empty-state title="No domains yet" description="Domains registered through your account will appear here." icon="language">
                <x-slot:actions>
                    <x-ui.button href="{{ route('store.index') }}" icon="add">Browse services</x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        @else
            <x-ui.empty-state title="No matching domains" description="Try another search or clear one or more filters." icon="search">
                <x-slot:actions>
                    <x-ui.button type="button" variant="secondary" data-async-filter-clear>Clear filters</x-ui.button>
                </x-slot:actions>
            </x-ui.empty-state>
        @endif
        <x-ui.loading.overlay class="rounded-md" size="md" label="Refreshing domains" data-async-filter-overlay style="display: none" />
    </div>
@else
    <div class="relative">
        <x-ui.table>
            <x-ui.table.head>
                <x-ui.table.row>
                    <x-ui.table.heading>Domain name</x-ui.table.heading>
                    <x-ui.table.heading>Registration date</x-ui.table.heading>
                    <x-ui.table.heading>Expiry date</x-ui.table.heading>
                    <x-ui.table.heading>Registrar</x-ui.table.heading>
                    <x-ui.table.heading>Auto-renewal</x-ui.table.heading>
                    <x-ui.table.heading>Domain status</x-ui.table.heading>
                    <x-ui.table.heading align="right"><span class="sr-only">Actions</span></x-ui.table.heading>
                </x-ui.table.row>
            </x-ui.table.head>
            <x-ui.table.body>
                @foreach ($domains as $domain)
                    @php
                        $domainStatus = strtolower($domain->status);
                        $statusTone = match (true) {
                            $domainStatus === 'active' => 'green',
                            str_contains($domainStatus, 'expir') => 'amber',
                            str_contains($domainStatus, 'pending'), str_contains($domainStatus, 'transfer') => 'blue',
                            str_contains($domainStatus, 'suspend'), str_contains($domainStatus, 'redemption'), str_contains($domainStatus, 'fail') => 'red',
                            default => 'slate',
                        };
                        $expiringSoon = $domain->isActive()
                            && $domain->expiryDate !== null
                            && $domain->expiryDate->greaterThanOrEqualTo(today())
                            && $domain->expiryDate->lessThanOrEqualTo(today()->addDays(30));
                    @endphp
                    <x-ui.table.row>
                        <x-ui.table.cell nowrap class="font-label">
                            <a href="{{ route('domains.show', $domain->id) }}" class="text-primary underline-offset-4 hover:underline">{{ $domain->domainName }}</a>
                        </x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($domain->registrationDate, true) }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>
                            <span @class(['text-warning' => $expiringSoon, 'text-error' => in_array($domainStatus, ['expired', 'redemption period'], true)])>
                                {{ auth()->user()->formatDateTime($domain->expiryDate, true) }}
                            </span>
                        </x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ $domain->registrar ?: '—' }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>
                            @if ($domain->autoRenew === null)
                                <span class="text-body-sm text-on-surface-variant">Managed automatically</span>
                            @else
                                <x-ui.badge :tone="$domain->autoRenew ? 'green' : 'slate'" dot>{{ $domain->autoRenew ? 'On' : 'Off' }}</x-ui.badge>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell nowrap>
                            <x-ui.badge :tone="$statusTone" dot>{{ $domain->status }}</x-ui.badge>
                            @if ($expiringSoon)
                                <span class="ml-1"><x-ui.badge tone="amber">Expiring soon</x-ui.badge></span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell align="right" nowrap>
                            <div class="flex justify-end gap-1">
                                <x-ui.button href="{{ route('domains.dns', $domain->id) }}" variant="ghost" size="sm">DNS</x-ui.button>
                                <x-ui.button href="{{ route('domains.show', $domain->id) }}" variant="secondary" size="sm">Manage</x-ui.button>
                            </div>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table.body>
        </x-ui.table>
        <x-ui.loading.overlay top="top-[37px]" class="rounded-b-md" size="md" label="Refreshing domains" data-async-filter-overlay style="display: none" />
    </div>

    <x-ui.pagination :paginator="$domains" />
@endif
