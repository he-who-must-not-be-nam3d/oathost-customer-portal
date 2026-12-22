<x-layouts::portal title="Domains">
    <x-ui.page-header
        title="Domains"
        description="Manage your domain registrations, renewals and registrar settings. Domain records and registrar capabilities are provided by WHMCS."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Domains']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('domains.transfer-in') }}" variant="secondary" icon="sync">Transfer a domain</x-ui.button>
            <x-ui.button href="{{ route('store.index') }}" icon="add">Register a domain</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($loadError)
        <x-ui.alert tone="danger">We could not load your domains right now. Please try again later.</x-ui.alert>
    @else
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Domain summary">
            <x-ui.stat-card label="Total domains" :value="$summary['total']" icon="language" tone="primary" />
            <x-ui.stat-card label="Active domains" :value="$summary['active']" icon="check_circle" tone="secondary" />
            <x-ui.stat-card label="Expiring soon" :value="$summary['expiring']" hint="Within 30 days" icon="schedule" tone="warning" />
            <x-ui.stat-card label="Expired domains" :value="$summary['expired']" icon="error" tone="error" />
        </section>

        <x-ui.card padding="sm">
            <form method="GET" action="{{ route('domains.index') }}" class="flex flex-wrap items-end gap-3">
                <x-form.input
                    name="q"
                    label="Search domains"
                    type="search"
                    :value="$query"
                    maxlength="100"
                    placeholder="Domain name or registrar"
                    class="min-w-52 flex-1"
                />
                <x-form.select
                    name="status"
                    label="Domain status"
                    placeholder="All statuses"
                    :options="$statuses->mapWithKeys(fn ($value) => [$value => $value])->all()"
                    :selected="$status"
                />
                <x-form.select
                    name="registrar"
                    label="Registrar"
                    placeholder="All registrars"
                    :options="$registrars->mapWithKeys(fn ($value) => [$value => $value])->all()"
                    :selected="$registrar"
                />
                <x-form.select
                    name="renewal"
                    label="Auto-renewal"
                    placeholder="All settings"
                    :options="['enabled' => 'Enabled', 'disabled' => 'Disabled', 'managed' => 'Managed by registrar']"
                    :selected="$renewal"
                />
                <x-form.select
                    name="per_page"
                    label="Rows"
                    :options="[10 => '10 per page', 25 => '25 per page', 50 => '50 per page']"
                    :selected="$perPage"
                />
                <x-ui.button type="submit" variant="secondary" icon="filter_list">Apply filters</x-ui.button>
                @if ($query !== '' || $status !== null || $registrar !== null || $renewal !== null || $perPage !== 10)
                    <x-ui.button href="{{ route('domains.index') }}" variant="ghost">Clear</x-ui.button>
                @endif
            </form>
        </x-ui.card>

        @if ($domains->isEmpty())
            @if ($summary['total'] === 0)
                <x-ui.empty-state title="No domains yet" description="Domains registered through your account will appear here." icon="language">
                    <x-slot:actions>
                        <x-ui.button href="{{ route('store.index') }}" icon="add">Browse services</x-ui.button>
                    </x-slot:actions>
                </x-ui.empty-state>
            @else
                <x-ui.empty-state title="No matching domains" description="Try another search or clear one or more filters." icon="search">
                    <x-slot:actions>
                        <x-ui.button href="{{ route('domains.index') }}" variant="secondary">Clear filters</x-ui.button>
                    </x-slot:actions>
                </x-ui.empty-state>
            @endif
        @else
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
                                    <span class="text-body-sm text-on-surface-variant">Managed in WHMCS</span>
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

            <x-ui.pagination :paginator="$domains" />
        @endif

        <x-ui.card title="Domain state guide" description="Statuses appear only when returned by WHMCS or the registrar. Availability depends on the TLD and registrar.">
            <div class="flex flex-wrap gap-2">
                <x-ui.badge tone="green" dot>Active</x-ui.badge>
                <x-ui.badge tone="blue" dot>Pending registration</x-ui.badge>
                <x-ui.badge tone="amber" dot>Expiring soon</x-ui.badge>
                <x-ui.badge tone="red" dot>Expired</x-ui.badge>
                <x-ui.badge tone="red" dot>Suspended</x-ui.badge>
                <x-ui.badge tone="red" dot>Redemption period</x-ui.badge>
                <x-ui.badge tone="blue" dot>Pending transfer</x-ui.badge>
                <x-ui.badge tone="red" dot>Transfer failed</x-ui.badge>
                <x-ui.badge tone="green" dot>Registrar locked</x-ui.badge>
                <x-ui.badge tone="amber" dot>Registrar unlocked</x-ui.badge>
            </div>
            <p class="mt-3 text-body-sm text-on-surface-variant">Lock state is not included in the current WHMCS domain response. Check it in the registrar controls before requesting a transfer.</p>
        </x-ui.card>
    @endif
</x-layouts::portal>
