<x-layouts::portal title="Invoices">
    <x-ui.page-header
        title="Invoices"
        description="View invoice history and statuses."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Invoices']]"
    />

    @php
        $statusOptions = collect(['Unpaid', 'Overdue', 'Payment Pending', 'Paid', 'Cancelled', 'Refunded'])->mapWithKeys(fn ($invoiceStatus) => [$invoiceStatus => $invoiceStatus])->all();
    @endphp

    <x-ui.card padding="sm">
        <form method="GET" action="{{ route('billing.invoices.index') }}">
            <div class="flex flex-wrap items-end gap-3">
                <x-form.input name="q" label="Search invoice history" type="search" :value="$query" maxlength="100" placeholder="Number, ID, status or date" class="min-w-52 flex-1" />
                <x-form.select
                    name="status"
                    label="Status"
                    placeholder="All statuses"
                    :options="$statusOptions"
                    :selected="$status"
                />
                <x-ui.button type="submit" icon="filter_list">Apply filters</x-ui.button>
                @if ($query !== '' || $status !== null)
                    <x-ui.button href="{{ route('billing.invoices.index') }}" variant="secondary">Clear</x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>

    @if ($searchTruncated)
        <x-ui.alert tone="warning">Search checked the most recent 1,000 invoices. Narrow the search with a status or a more specific query to find older records.</x-ui.alert>
    @endif

    @if ($loadError)
        <x-ui.alert tone="danger">Invoice history is temporarily unavailable. Please try again later.</x-ui.alert>
    @elseif ($invoices->isEmpty())
        <x-ui.empty-state title="No invoices found" description="There are no invoices matching these filters." icon="receipt_long" />
    @else
        <x-ui.table>
            <x-ui.table.head>
                <x-ui.table.row>
                    <x-ui.table.heading>Invoice</x-ui.table.heading>
                    <x-ui.table.heading>Date</x-ui.table.heading>
                    <x-ui.table.heading>Due date</x-ui.table.heading>
                    <x-ui.table.heading>Status</x-ui.table.heading>
                    <x-ui.table.heading align="right">Total</x-ui.table.heading>
                    <x-ui.table.heading align="right"><span class="sr-only">Details</span></x-ui.table.heading>
                </x-ui.table.row>
            </x-ui.table.head>
            <x-ui.table.body>
                @foreach ($invoices as $invoice)
                    <x-ui.table.row>
                        <x-ui.table.cell nowrap class="font-label">{{ $invoice->number ?: '#'.$invoice->id }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($invoice->date, true) }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($invoice->dueDate, true) }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>
                            <x-ui.badge :tone="strtolower($invoice->status) === 'overdue' ? 'red' : ($invoice->isOutstanding() ? 'amber' : 'slate')" dot>{{ $invoice->status }}</x-ui.badge>
                        </x-ui.table.cell>
                        <x-ui.table.cell align="right" nowrap class="font-label">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $invoice->total }}</x-ui.table.cell>
                        <x-ui.table.cell align="right" nowrap>
                            <a href="{{ route('billing.invoices.show', $invoice->id) }}" class="font-label text-primary underline-offset-4 hover:underline">View details</a>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table.body>
        </x-ui.table>
        <x-ui.pagination :paginator="$invoices" />
    @endif
</x-layouts::portal>
