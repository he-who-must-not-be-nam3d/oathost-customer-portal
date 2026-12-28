@php
    $invoice = $details->invoice;
    $status = strtolower($invoice->status);
    $statusTone = match (true) {
        $status === 'paid' => 'green',
        $status === 'overdue' => 'red',
        $invoice->isOutstanding() => 'amber',
        default => 'slate',
    };
    $singleGateway = ! $methodsError && $invoice->isOutstanding() && count($methods) === 1;
    $singleGatewayCspNonce = $singleGateway ? \Illuminate\Support\Facades\Vite::cspNonce() : null;
@endphp

<x-layouts::portal :title="'Pay invoice '.($invoice->number ?: '#'.$invoice->id)">
    <x-ui.page-header
        :title="'Pay invoice '.($invoice->number ?: '#'.$invoice->id)"
        description="Review the payment options available for this invoice."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Invoices', 'url' => route('billing.invoices.index')], ['label' => $invoice->number ?: '#'.$invoice->id, 'url' => route('billing.invoices.show', $invoice->id)], ['label' => 'Pay']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('billing.invoices.show', $invoice->id) }}" variant="secondary" icon="arrow_back">Back to invoice</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-form.error-summary />

    @if (! $invoice->isOutstanding())
        <x-ui.alert tone="success">This invoice does not have an outstanding balance.</x-ui.alert>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card title="Amount due">
            <x-ui.detail-list>
                <x-ui.detail-item label="Invoice"><x-ui.badge :tone="$statusTone" dot>{{ $invoice->status }}</x-ui.badge></x-ui.detail-item>
                <x-ui.detail-item label="Due date">{{ auth()->user()->formatDateTime($invoice->dueDate, true) }}</x-ui.detail-item>
                <x-ui.detail-item label="Invoice total" value-class="font-label text-title-md text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $invoice->total }}</x-ui.detail-item>
                @if ($details->balance !== null)
                    <x-ui.detail-item label="Outstanding balance" value-class="font-label text-title-md text-on-surface">{{ $invoice->currencyCode ? $invoice->currencyCode.' ' : '' }}{{ $details->balance }}</x-ui.detail-item>
                @endif
            </x-ui.detail-list>
        </x-ui.card>

        <x-ui.card title="Payment reference">
            <p class="text-body-sm text-on-surface">Use <span class="font-label">{{ $invoice->number ?: '#'.$invoice->id }}</span> as the payment reference where a reference is requested.</p>
            <p class="mt-2 text-body-sm text-on-surface-variant">Invoice status is updated once the payment has been confirmed.</p>
        </x-ui.card>
    </div>

    @if ($invoice->isOutstanding())
        <x-ui.card
            :title="$singleGateway ? 'Continue to '.$methods[0]->displayName : 'Payment options'"
            :description="$singleGateway ? 'Your only available payment method is ready. You will be redirected to complete payment.' : 'Choose an available payment method to continue.'"
        >
            @if ($methodsError)
                <x-ui.alert tone="warning">Payment options could not be loaded. Please try again later.</x-ui.alert>
            @elseif (count($methods) === 0)
                <x-ui.empty-state title="No payment options available" description="There are no payment methods available for this invoice right now. Please contact support for assistance." icon="payments" />
            @else
                @if ($singleGateway)
                    <p class="text-body-sm text-on-surface-variant">Connecting to {{ $methods[0]->displayName }}. If you are not redirected, use the button below.</p>
                @endif
                <ul class="grid gap-3 {{ $singleGateway ? '' : 'sm:grid-cols-2' }}">
                    @foreach ($methods as $method)
                        <li class="rounded-md border border-outline-variant bg-surface-container-low p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-label text-title-sm text-on-surface">{{ $method->displayName }}</p>
                                @if ($details->paymentMethod === $method->module)
                                    <x-ui.badge tone="blue">Selected</x-ui.badge>
                                @else
                                    <x-ui.badge tone="green">Available</x-ui.badge>
                                @endif
                            </div>
                            <form
                                method="POST"
                                action="{{ route('billing.invoices.pay.initiate', ['invoice' => $invoice->id]) }}"
                                class="mt-3"
                                @if ($singleGateway) id="single-gateway-payment" @endif
                            >
                                @csrf
                                <input type="hidden" name="gateway" value="{{ $method->module }}">
                                <x-ui.button type="submit" icon="arrow_forward" icon-position="right">Continue with {{ $method->displayName }}</x-ui.button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-4 text-body-sm text-on-surface-variant">You may be redirected to your payment provider or shown payment instructions. This page does not collect card or bank details. Invoice status changes only after payment is confirmed.</p>
                @if ($singleGateway)
                    <script @if ($singleGatewayCspNonce) nonce="{{ $singleGatewayCspNonce }}" @endif>
                        document.getElementById('single-gateway-payment')?.requestSubmit();
                    </script>
                @endif
            @endif
        </x-ui.card>
    @endif

    <div class="flex flex-wrap gap-3">
        <x-ui.button href="{{ route('billing.invoices.download', $invoice->id) }}" variant="secondary" icon="download" data-no-page-loading>Download invoice</x-ui.button>
        <x-ui.button href="{{ route('payments.index') }}" variant="ghost" icon="receipt_long">Payment history</x-ui.button>
    </div>
</x-layouts::portal>
