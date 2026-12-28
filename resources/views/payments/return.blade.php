@php
    $invoice = $details->invoice;
    $paid = strcasecmp($invoice->status, 'Paid') === 0;
    $status = strtolower($invoice->status);
    $statusTone = match (true) {
        $paid => 'green',
        $status === 'overdue' => 'red',
        $invoice->isOutstanding() => 'amber',
        default => 'slate',
    };
    $state = $state ?? 'returned';
    $cancelled = $state === 'cancelled';
    $pending = $state === 'pending';
    $title = match (true) {
        $paid => 'Payment confirmed',
        $cancelled => 'Payment cancelled',
        $pending => 'Payment pending',
        default => 'Payment returned',
    };
    $invoiceLabel = $invoice->number ?: '#'.$invoice->id;
@endphp

<x-layouts::portal :title="$title">
    <x-ui.page-header
        :title="$title"
        description="Review the current status of this invoice."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Invoices', 'url' => route('billing.invoices.index')], ['label' => $invoiceLabel, 'url' => route('billing.invoices.show', $invoice->id)], ['label' => $title]]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('billing.invoices.show', $invoice->id) }}" variant="secondary" icon="arrow_back">Back to invoice</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($paid)
        <x-ui.alert tone="success" title="Payment confirmed">
            The confirmed payment has been applied to invoice {{ $invoiceLabel }}.
        </x-ui.alert>
    @elseif ($cancelled)
        <x-ui.alert tone="warning" title="Payment not confirmed">
            No payment is confirmed on this page. If you completed a payment, confirmation can still arrive from your payment provider.
        </x-ui.alert>
    @elseif ($pending)
        <x-ui.alert tone="info" title="Complete your payment">
            Your payment is awaiting completion. Invoice status changes only after the payment is confirmed.
        </x-ui.alert>
    @else
        <x-ui.alert tone="info" title="Awaiting payment confirmation">
            Your payment has not been confirmed yet. Invoice status changes only after the payment is confirmed.
        </x-ui.alert>
    @endif

    @if ($attempt)
        <x-ui.card title="Payment reference" description="Details for the most recent payment attempt started from this portal session.">
            <x-ui.detail-list>
                <x-ui.detail-item label="Reference" value-class="font-label text-on-surface">{{ $attempt['reference'] }}</x-ui.detail-item>
                <x-ui.detail-item label="Started">{{ auth()->user()->formatDateTime(\Carbon\CarbonImmutable::createFromTimestamp($attempt['recorded_at'])) }}</x-ui.detail-item>
            </x-ui.detail-list>
            @if ($pending && filled($attempt['message']))
                <p class="mt-4 whitespace-pre-line text-body-sm text-on-surface">{{ $attempt['message'] }}</p>
            @elseif ($pending && ! $paid)
                <p class="mt-4 text-body-sm text-on-surface-variant">Complete the payment steps with your provider, then refresh this page.</p>
            @endif
            @if ($pending && $attempt['poll_after_seconds'] !== null)
                <p class="mt-2 text-body-sm text-on-surface-variant">You can refresh the status after about {{ $attempt['poll_after_seconds'] }} seconds.</p>
            @endif
        </x-ui.card>
    @endif

    <x-ui.card title="Invoice status">
        <x-ui.detail-list>
            <x-ui.detail-item label="Invoice">{{ $invoiceLabel }}</x-ui.detail-item>
            <x-ui.detail-item label="Status"><x-ui.badge :tone="$statusTone" dot>{{ $invoice->status }}</x-ui.badge></x-ui.detail-item>
            <x-ui.detail-item label="Due date">{{ auth()->user()->formatDateTime($invoice->dueDate, true) }}</x-ui.detail-item>
            <x-ui.detail-item label="Invoice total" value-class="font-label text-title-md text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $invoice->total }}</x-ui.detail-item>
            @if ($details->balance !== null)
                <x-ui.detail-item label="Outstanding balance" value-class="font-label text-title-md text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->balance }}</x-ui.detail-item>
            @endif
        </x-ui.detail-list>
    </x-ui.card>

    <div class="flex flex-wrap gap-3">
        @if ($pending)
            <x-ui.button href="{{ route('payments.pending', $invoice->id) }}" icon="refresh">Refresh status</x-ui.button>
        @endif
        @if ($invoice->isOutstanding())
            <x-ui.button href="{{ route('billing.invoices.pay', $invoice->id) }}" icon="payments">{{ $pending ? 'Choose payment method' : 'View payment options' }}</x-ui.button>
        @endif
        <x-ui.button href="{{ route('payments.index') }}" variant="secondary" icon="receipt_long">Payment history</x-ui.button>
    </div>
</x-layouts::portal>
