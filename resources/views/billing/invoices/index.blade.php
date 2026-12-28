<x-layouts::portal title="Invoices">
    <x-ui.page-header
        title="Invoices"
        description="View invoice history and statuses."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Invoices']]"
    />

    @php
        $statusOptions = collect(['Unpaid', 'Overdue', 'Payment Pending', 'Paid', 'Cancelled', 'Refunded'])->mapWithKeys(fn ($invoiceStatus) => [$invoiceStatus => $invoiceStatus])->all();
    @endphp

    <div data-async-table-filter>
        <x-ui.card padding="sm">
            <form method="GET" action="{{ route('billing.invoices.index') }}" data-async-filter-form data-no-page-loading class="flex flex-wrap items-end gap-3">
                <x-form.input
                    name="q"
                    label="Search invoice history"
                    type="search"
                    :value="$query"
                    maxlength="100"
                    placeholder="Number, ID, status or date"
                    class="min-w-52 flex-1"
                    data-async-filter-field
                    data-default-value=""
                />
                <x-form.select
                    name="status"
                    label="Status"
                    placeholder="All statuses"
                    :options="$statusOptions"
                    :selected="$status"
                    data-async-filter-field
                    data-default-value=""
                />
                <x-ui.button type="button" variant="ghost" data-async-filter-clear>Clear</x-ui.button>
            </form>
        </x-ui.card>

        <div data-async-filter-error role="alert" class="mt-3" style="display: none">
            <x-ui.alert tone="warning">Invoice history could not be refreshed. Your current results are still shown.</x-ui.alert>
        </div>

        <div data-async-filter-results aria-live="polite" aria-busy="false" class="mt-3">
            @include('billing.invoices.index-results')
        </div>
    </div>
</x-layouts::portal>
