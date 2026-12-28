@php
    $invoice = $details->invoice;
    $status = strtolower($invoice->status);
    $statusTone = match (true) {
        $status === 'paid' => 'green',
        $status === 'overdue' => 'red',
        $invoice->isOutstanding() => 'amber',
        default => 'slate',
    };
@endphp

<x-layouts::portal :title="'Invoice '.($invoice->number ?: '#'.$invoice->id)">
    <x-ui.page-header
        :title="$invoice->number ?: '#'.$invoice->id"
        :description="'Invoice details · #'.$invoice->id"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Invoices', 'url' => route('billing.invoices.index')], ['label' => $invoice->number ?: '#'.$invoice->id]]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="$statusTone" dot>{{ $invoice->status }}</x-ui.badge>
            <x-ui.button href="{{ route('billing.invoices.download', $invoice->id) }}" variant="secondary" icon="download" data-no-page-loading>Download invoice</x-ui.button>
            @if ($invoice->isOutstanding())
                <x-ui.button href="{{ route('billing.invoices.pay', $invoice->id) }}" icon="payments">Pay invoice</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card title="Invoice details">
        <x-ui.detail-list>
            <x-ui.detail-item label="Invoice number" value-class="font-label text-title-md text-on-surface">{{ $invoice->number ?: '#'.$invoice->id }}</x-ui.detail-item>
            <x-ui.detail-item label="Invoice date">{{ auth()->user()->formatDateTime($invoice->date, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Due date">{{ auth()->user()->formatDateTime($invoice->dueDate, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Status"><x-ui.badge :tone="$statusTone" dot>{{ $invoice->status }}</x-ui.badge></x-ui.detail-item>
            @if ($details->paymentMethod)
                <x-ui.detail-item label="Payment method">{{ $details->paymentMethod }}</x-ui.detail-item>
            @endif
            @if ($details->datePaid)
                <x-ui.detail-item label="Date paid">{{ auth()->user()->formatDateTime($details->datePaid, true) }}</x-ui.detail-item>
            @endif
        </x-ui.detail-list>
    </x-ui.card>

    <x-ui.card title="Invoice items" description="Descriptions, tax flags and amounts for this invoice.">
        @if (count($details->items) > 0)
            <x-ui.table>
                <x-ui.table.head>
                    <x-ui.table.row>
                        <x-ui.table.heading>Description</x-ui.table.heading>
                        <x-ui.table.heading>Type</x-ui.table.heading>
                        <x-ui.table.heading>Taxed</x-ui.table.heading>
                        <x-ui.table.heading align="right">Amount</x-ui.table.heading>
                    </x-ui.table.row>
                </x-ui.table.head>
                <x-ui.table.body>
                    @foreach ($details->items as $item)
                        <x-ui.table.row>
                            <x-ui.table.cell class="min-w-48">{{ $item->description ?: 'Invoice item' }}</x-ui.table.cell>
                            <x-ui.table.cell nowrap>{{ $item->type ?: '—' }}</x-ui.table.cell>
                            <x-ui.table.cell nowrap>{{ $item->taxed ? 'Yes' : 'No' }}</x-ui.table.cell>
                            <x-ui.table.cell align="right" nowrap class="font-label">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $item->amount }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table.body>
            </x-ui.table>
        @else
            <x-ui.empty-state title="Invoice items unavailable" description="Line items are not available for this invoice." icon="receipt_long" />
        @endif
    </x-ui.card>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card title="Invoice notes">
            @if ($details->notes)
                <p class="whitespace-pre-line text-body-sm text-on-surface">{{ $details->notes }}</p>
            @else
                <p class="text-body-sm text-on-surface-variant">No invoice notes are available.</p>
            @endif
        </x-ui.card>

        <x-ui.card title="Totals" description="Tax and credit rows are shown when included on the invoice.">
            <dl class="flex flex-col gap-3 text-body-sm">
                @if ($details->subtotal !== null)
                    <div class="flex items-center justify-between gap-4"><dt class="text-on-surface-variant">Subtotal</dt><dd class="font-label text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->subtotal }}</dd></div>
                @endif
                @if ($details->credit !== null && (float) $details->credit !== 0.0)
                    <div class="flex items-center justify-between gap-4"><dt class="text-on-surface-variant">Credit</dt><dd class="font-label text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->credit }}</dd></div>
                @endif
                @if ($details->tax !== null)
                    <div class="flex items-center justify-between gap-4"><dt class="text-on-surface-variant">Tax{{ $details->taxRate !== null ? ' ('.$details->taxRate.'%)' : '' }}</dt><dd class="font-label text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->tax }}</dd></div>
                @endif
                @if ($details->tax2 !== null)
                    <div class="flex items-center justify-between gap-4"><dt class="text-on-surface-variant">Additional tax{{ $details->taxRate2 !== null ? ' ('.$details->taxRate2.'%)' : '' }}</dt><dd class="font-label text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->tax2 }}</dd></div>
                @endif
                <div class="flex items-center justify-between gap-4 border-t border-outline-variant pt-3"><dt class="font-label text-title-sm text-on-surface">Invoice total</dt><dd class="font-headline text-title-lg text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $invoice->total }}</dd></div>
                @if ($details->balance !== null)
                    <div class="flex items-center justify-between gap-4"><dt class="font-label text-on-surface">Outstanding balance</dt><dd class="font-label text-title-sm text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->balance }}</dd></div>
                @endif
            </dl>
        </x-ui.card>
    </div>

    <x-ui.card title="Payment and download" description="Download a copy of this invoice or review the payment options available for it.">
        <div class="flex flex-wrap gap-3">
            @if ($invoice->isOutstanding())
                <x-ui.button href="{{ route('billing.invoices.pay', $invoice->id) }}" icon="payments">Pay invoice</x-ui.button>
            @endif
            <x-ui.button href="{{ route('billing.invoices.download', $invoice->id) }}" variant="secondary" icon="download" data-no-page-loading>Download invoice</x-ui.button>
        </div>
        <p class="mt-3 text-body-sm text-on-surface-variant">Payment status updates once the payment has been confirmed.</p>
    </x-ui.card>
</x-layouts::portal>
