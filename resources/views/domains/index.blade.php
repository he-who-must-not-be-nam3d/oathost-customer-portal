<x-layouts::portal title="Domains">
    <x-ui.page-header
        title="Domains"
        description="Manage your domain registrations, renewals and settings."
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

        <div data-async-table-filter>
            <x-ui.card padding="sm">
                <form method="GET" action="{{ route('domains.index') }}" data-async-filter-form data-no-page-loading class="flex flex-wrap items-end gap-3">
                    <x-form.input
                        name="q"
                        label="Search domains"
                        type="search"
                        :value="$query"
                        maxlength="100"
                        placeholder="Domain name or registrar"
                        class="min-w-52 flex-1"
                        data-async-filter-field
                        data-default-value=""
                    />
                    <x-form.select
                        name="status"
                        label="Domain status"
                        placeholder="All statuses"
                        :options="$statuses->mapWithKeys(fn ($value) => [$value => $value])->all()"
                        :selected="$status"
                        data-async-filter-field
                        data-default-value=""
                    />
                    <x-form.select
                        name="registrar"
                        label="Registrar"
                        placeholder="All registrars"
                        :options="$registrars->mapWithKeys(fn ($value) => [$value => $value])->all()"
                        :selected="$registrar"
                        data-async-filter-field
                        data-default-value=""
                    />
                    <x-form.select
                        name="renewal"
                        label="Auto-renewal"
                        placeholder="All settings"
                        :options="['enabled' => 'Enabled', 'disabled' => 'Disabled', 'managed' => 'Managed by registrar']"
                        :selected="$renewal"
                        data-async-filter-field
                        data-default-value=""
                    />
                    <x-form.select
                        name="per_page"
                        label="Rows"
                        :options="[10 => '10 per page', 25 => '25 per page', 50 => '50 per page']"
                        :selected="$perPage"
                        data-async-filter-field
                        data-default-value="10"
                    />
                    <x-ui.button type="button" variant="ghost" data-async-filter-clear>Clear</x-ui.button>
                </form>
            </x-ui.card>

            <div data-async-filter-error role="alert" class="mt-3" style="display: none">
                <x-ui.alert tone="warning">The domain list could not be refreshed. Your current results are still shown.</x-ui.alert>
            </div>

            <div data-async-filter-results aria-live="polite" aria-busy="false" class="mt-3">
                @include('domains.index-results')
            </div>
        </div>

        <x-ui.card title="Domain state guide" description="Statuses appear when reported by the registrar. Availability depends on the TLD and registrar.">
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
            <p class="mt-3 text-body-sm text-on-surface-variant">Registrar lock status is not shown here. Contact support before requesting a transfer if you are unsure whether your domain is locked.</p>
        </x-ui.card>
    @endif
</x-layouts::portal>
