@if ($loadError)
    <div class="relative">
        <x-ui.alert tone="danger">Invoice history is temporarily unavailable. Please try again later.</x-ui.alert>
        <x-ui.loading.overlay class="rounded-md" size="md" label="Refreshing invoices" data-async-filter-overlay style="display: none" />
    </div>
@else
    @if ($searchTruncated)
        <x-ui.alert tone="warning">Search checked the most recent 1,000 invoices. Narrow the search with a status or a more specific query to find older records.</x-ui.alert>
    @endif

    @if ($invoices->isEmpty())
        <div class="relative">
            <x-ui.empty-state title="No invoices found" description="There are no invoices matching these filters." icon="receipt_long" />
            <x-ui.loading.overlay class="rounded-md" size="md" label="Refreshing invoices" data-async-filter-overlay style="display: none" />
        </div>
    @else
        <div class="relative">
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
            <x-ui.loading.overlay top="top-[37px]" class="rounded-b-md" size="md" label="Refreshing invoices" data-async-filter-overlay style="display: none" />
        </div>
        <x-ui.pagination :paginator="$invoices" />
    @endif
@endif
