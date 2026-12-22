<x-layouts::portal title="Payments">
    <x-ui.page-header
        title="Payments"
        description="Review available payment methods, outstanding invoices and recorded payments."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Payments']]"
    >
        <x-slot:actions>
            <form method="POST" action="{{ route('payments.refresh') }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" icon="refresh">Refresh status</x-ui.button>
            </form>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <x-ui.card title="Available payment methods" description="Methods available for your account. Availability can vary by invoice and currency.">
        @if ($methodsError)
            <x-ui.alert tone="warning">Payment methods could not be loaded.</x-ui.alert>
        @elseif (count($methods) === 0)
            <p class="text-body-sm text-on-surface-variant">No payment methods are currently available.</p>
        @else
            <ul class="flex flex-wrap gap-2">
                @foreach ($methods as $method)
                    <li><x-ui.badge tone="blue">{{ $method->displayName }}</x-ui.badge></li>
                @endforeach
            </ul>
            <p class="mt-3 font-label text-label-sm text-on-surface-variant">Choose from the payment options on an invoice. An invoice remains unpaid or pending until payment is confirmed. The portal does not collect card or bank details.</p>
        @endif
    </x-ui.card>

    <x-ui.card title="Invoices needing attention" description="Invoice statuses are refreshed whenever this page loads.">
        @if ($invoicesError)
            <x-ui.alert tone="danger">Invoice status could not be refreshed. Please try again later.</x-ui.alert>
        @elseif (count($invoices) === 0)
            <p class="text-body-sm text-on-surface-variant">There are no unpaid, overdue or pending-payment invoices.</p>
        @else
            <x-ui.table>
                <x-ui.table.head>
                    <x-ui.table.row>
                        <x-ui.table.heading>Invoice</x-ui.table.heading>
                        <x-ui.table.heading>Status</x-ui.table.heading>
                        <x-ui.table.heading>Due</x-ui.table.heading>
                        <x-ui.table.heading align="right">Total</x-ui.table.heading>
                        <x-ui.table.heading align="right"><span class="sr-only">Payment</span></x-ui.table.heading>
                    </x-ui.table.row>
                </x-ui.table.head>
                <x-ui.table.body>
                    @foreach ($invoices as $invoice)
                        <x-ui.table.row>
                            <x-ui.table.cell nowrap class="font-label">{{ $invoice->number ?: '#'.$invoice->id }}</x-ui.table.cell>
                            <x-ui.table.cell nowrap>
                                <x-ui.badge :tone="strtolower($invoice->status) === 'overdue' ? 'red' : 'amber'" dot>{{ $invoice->status }}</x-ui.badge>
                            </x-ui.table.cell>
                            <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($invoice->dueDate, true) }}</x-ui.table.cell>
                            <x-ui.table.cell align="right" nowrap class="font-label">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $invoice->total }}</x-ui.table.cell>
                            <x-ui.table.cell align="right" nowrap>
                                <a href="{{ route('billing.invoices.pay', $invoice->id) }}" class="font-label text-primary underline-offset-4 hover:underline">Pay invoice</a>
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table.body>
            </x-ui.table>
        @endif
    </x-ui.card>

    <x-ui.card title="Transaction history" description="Recorded payments for your account. Pending invoice status remains until payment is confirmed.">
        @if ($transactionsError)
            <x-ui.alert tone="warning">Transaction history could not be loaded.</x-ui.alert>
        @elseif (count($transactions) === 0)
            <p class="text-body-sm text-on-surface-variant">No transactions are available.</p>
        @else
            <x-ui.table>
                <x-ui.table.head>
                    <x-ui.table.row>
                        <x-ui.table.heading>Date</x-ui.table.heading>
                        <x-ui.table.heading>Transaction</x-ui.table.heading>
                        <x-ui.table.heading>Gateway</x-ui.table.heading>
                        <x-ui.table.heading>Invoice</x-ui.table.heading>
                        <x-ui.table.heading align="right">Amount</x-ui.table.heading>
                    </x-ui.table.row>
                </x-ui.table.head>
                <x-ui.table.body>
                    @foreach ($transactions as $transaction)
                        <x-ui.table.row>
                            <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($transaction->date) }}</x-ui.table.cell>
                            <x-ui.table.cell class="min-w-48">{{ $transaction->description ?: 'Transaction' }}</x-ui.table.cell>
                            <x-ui.table.cell nowrap>{{ $transaction->gateway ?: '—' }}</x-ui.table.cell>
                            <x-ui.table.cell nowrap>
                                @if ($transaction->invoiceId !== null)
                                    <a href="{{ route('billing.invoices.show', $transaction->invoiceId) }}" class="font-label text-primary underline-offset-4 hover:underline">Invoice #{{ $transaction->invoiceId }}</a>
                                @else
                                    Transaction #{{ $transaction->id }}
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell align="right" nowrap class="font-label">
                                @if ($transaction->isRefundOrPayout())
                                    &minus;{{ $transaction->amountOut }}
                                @else
                                    {{ $transaction->amount }}
                                @endif
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table.body>
            </x-ui.table>
        @endif
    </x-ui.card>
</x-layouts::portal>
