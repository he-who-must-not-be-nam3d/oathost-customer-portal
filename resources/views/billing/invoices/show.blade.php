@php
    $invoice = $details->invoice;
    $user = auth()->user();
    $currency = $invoice->currencyCode ? $invoice->currencyCode.' ' : '';
    $status = strtolower($invoice->status);
    $statusTone = match (true) {
        $status === 'paid' => 'green',
        $status === 'overdue' => 'red',
        $invoice->isOutstanding() => 'amber',
        default => 'slate',
    };
    $addressLines = array_filter([
        $user->companyname,
        $user->address1,
        $user->address2,
        trim(implode(', ', array_filter([$user->city, $user->state, $user->postcode]))),
        $user->country,
    ], static fn (?string $line): bool => filled($line));
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp

<x-layouts::portal :title="'Invoice '.($invoice->number ?: '#'.$invoice->id)">
    <x-ui.page-header
        class="print:hidden"
        :title="'Invoice '.($invoice->number ?: '#'.$invoice->id)"
        description="Review your invoice and complete payment securely."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Invoices', 'url' => route('billing.invoices.index')], ['label' => $invoice->number ?: '#'.$invoice->id]]"
    >
        <x-slot:actions>
            <x-ui.button type="button" id="print-invoice-button" variant="secondary" icon="print">Print invoice</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-form.error-summary class="mb-5 print:hidden" />

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-5 print:hidden">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($stkPolling ?? null)
        <x-portal.mpesa-stk-status
            :status-url="route('billing.invoices.payment-status', ['invoice' => $invoice->id])"
            :remaining-seconds="$stkPolling['remaining_seconds']"
            :initial-message="$stkPolling['message']"
        />
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-12">
        <div class="min-w-0 lg:col-span-8">
            <section id="invoice-document" class="overflow-hidden rounded-md border border-outline-variant bg-surface-container-lowest shadow-card print:border-0 print:shadow-none">
                <div class="flex flex-col gap-5 border-b border-outline-variant p-6 sm:flex-row sm:items-start sm:justify-between sm:p-8">
                    <div>
                        <p class="font-headline text-headline-md text-primary">Oathost</p>
                        <p class="mt-1 text-body-sm text-on-surface-variant">Billing invoice</p>
                        <h2 class="mt-5 font-headline text-headline-lg text-on-surface">{{ $invoice->number ?: '#'.$invoice->id }}</h2>
                    </div>

                    <div class="flex flex-col items-start gap-2 sm:items-end">
                        <x-ui.badge :tone="$statusTone" dot>{{ $invoice->status }}</x-ui.badge>
                        <dl class="grid grid-cols-[auto_auto] gap-x-3 gap-y-1 text-body-sm">
                            <dt class="text-on-surface-variant">Issued</dt>
                            <dd class="font-label text-on-surface">{{ $user->formatDateTime($invoice->date, true) }}</dd>
                            <dt class="text-on-surface-variant">Due</dt>
                            <dd class="font-label text-on-surface">{{ $user->formatDateTime($invoice->dueDate, true) }}</dd>
                        </dl>
                    </div>
                </div>

                <div class="grid gap-6 border-b border-outline-variant p-6 sm:grid-cols-2 sm:p-8">
                    <div>
                        <h3 class="font-label text-label-md uppercase tracking-wide text-on-surface-variant">Billed to</h3>
                        <p class="mt-2 font-label text-title-md text-on-surface">{{ $user->name }}</p>
                        @if ($user->email)
                            <p class="mt-1 text-body-sm text-on-surface-variant">{{ $user->email }}</p>
                        @endif
                        @if ($user->phonenumber)
                            <p class="mt-0.5 text-body-sm text-on-surface-variant">{{ $user->phonenumber }}</p>
                        @endif
                        @if ($addressLines !== [])
                            <div class="mt-2 flex flex-col text-body-sm text-on-surface-variant">
                                @foreach ($addressLines as $line)
                                    <span>{{ $line }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="sm:text-right">
                        <h3 class="font-label text-label-md uppercase tracking-wide text-on-surface-variant">Invoice summary</h3>
                        <dl class="mt-2 flex flex-col gap-1.5 text-body-sm">
                            <div class="flex justify-between gap-4 sm:justify-end sm:gap-6">
                                <dt class="text-on-surface-variant">Invoice ID</dt>
                                <dd class="font-label text-on-surface">#{{ $invoice->id }}</dd>
                            </div>
                            @if ($details->paymentMethod)
                                <div class="flex justify-between gap-4 sm:justify-end sm:gap-6">
                                    <dt class="text-on-surface-variant">Payment method</dt>
                                    <dd class="font-label text-on-surface">{{ $details->paymentMethod }}</dd>
                                </div>
                            @endif
                            @if ($details->datePaid)
                                <div class="flex justify-between gap-4 sm:justify-end sm:gap-6">
                                    <dt class="text-on-surface-variant">Date paid</dt>
                                    <dd class="font-label text-on-surface">{{ $user->formatDateTime($details->datePaid, true) }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                </div>

                <div class="p-6 sm:p-8">
                    <h3 class="font-headline text-title-lg text-on-surface">Invoice items</h3>

                    @if (count($details->items) > 0)
                        <div class="mt-4 overflow-x-auto rounded-md border border-outline-variant">
                            <table class="w-full border-collapse text-left text-body-sm text-on-surface">
                                <thead class="border-b border-outline-variant bg-surface-container-low">
                                    <tr>
                                        <th scope="col" class="px-4 py-2.5 font-label text-label-md text-on-surface-variant">Description</th>
                                        <th scope="col" class="px-4 py-2.5 font-label text-label-md text-on-surface-variant">Type</th>
                                        <th scope="col" class="px-4 py-2.5 font-label text-label-md text-on-surface-variant">Taxed</th>
                                        <th scope="col" class="px-4 py-2.5 text-right font-label text-label-md text-on-surface-variant">Amount</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-outline-variant">
                                    @foreach ($details->items as $item)
                                        <tr>
                                            <td class="min-w-48 px-4 py-3 align-top text-on-surface">{{ $item->description ?: 'Invoice item' }}</td>
                                            <td class="whitespace-nowrap px-4 py-3 align-top text-on-surface-variant">{{ $item->type ?: '—' }}</td>
                                            <td class="whitespace-nowrap px-4 py-3 align-top text-on-surface-variant">{{ $item->taxed ? 'Yes' : 'No' }}</td>
                                            <td class="whitespace-nowrap px-4 py-3 text-right align-top font-label text-on-surface">{{ $currency }}{{ $item->amount }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="mt-4">
                            <x-ui.empty-state title="Invoice items unavailable" description="Line items are not available for this invoice." icon="receipt_long" />
                        </div>
                    @endif

                    @if ($details->notes)
                        <div class="mt-6 rounded-md border border-outline-variant bg-surface-container-low p-4">
                            <h4 class="font-label text-label-lg text-on-surface">Invoice notes</h4>
                            <p class="mt-2 whitespace-pre-line text-body-sm text-on-surface">{{ $details->notes }}</p>
                        </div>
                    @endif

                    <div class="mt-6 flex justify-end border-t border-outline-variant pt-6">
                        <dl class="flex w-full max-w-sm flex-col gap-3 text-body-sm">
                            @if ($details->subtotal !== null)
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="text-on-surface-variant">Subtotal</dt>
                                    <dd class="font-label text-on-surface">{{ $currency }}{{ $details->subtotal }}</dd>
                                </div>
                            @endif
                            @if ($details->credit !== null && (float) $details->credit !== 0.0)
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="text-on-surface-variant">Credit</dt>
                                    <dd class="font-label text-on-surface">{{ $currency }}{{ $details->credit }}</dd>
                                </div>
                            @endif
                            @if ($details->tax !== null)
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="text-on-surface-variant">Tax{{ $details->taxRate !== null ? ' ('.$details->taxRate.'%)' : '' }}</dt>
                                    <dd class="font-label text-on-surface">{{ $currency }}{{ $details->tax }}</dd>
                                </div>
                            @endif
                            @if ($details->tax2 !== null)
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="text-on-surface-variant">Additional tax{{ $details->taxRate2 !== null ? ' ('.$details->taxRate2.'%)' : '' }}</dt>
                                    <dd class="font-label text-on-surface">{{ $currency }}{{ $details->tax2 }}</dd>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-4 border-t border-outline-variant pt-3">
                                <dt class="font-label text-title-sm text-on-surface">Invoice total</dt>
                                <dd class="font-headline text-title-lg text-on-surface">{{ $currency }}{{ $invoice->total }}</dd>
                            </div>
                            @if ($details->balance !== null)
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="font-label text-on-surface">Outstanding balance</dt>
                                    <dd class="font-label text-title-sm text-on-surface">{{ $currency }}{{ $details->balance }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                </div>
            </section>
        </div>

        <aside class="min-w-0 lg:sticky lg:top-6 lg:col-span-4 print:hidden" aria-label="Payment options">
            <section class="rounded-md border border-outline-variant bg-surface-container-lowest p-5 shadow-card">
                <div class="border-b border-outline-variant pb-5">
                    <p class="font-label text-label-md uppercase tracking-wide text-on-surface-variant">Payment</p>
                    @if ($invoice->isOutstanding())
                        <h2 class="mt-1 font-headline text-headline-md text-on-surface">Complete payment</h2>
                        <p class="mt-3 text-body-sm text-on-surface-variant">Amount due</p>
                        <p class="font-headline text-headline-lg text-on-surface">{{ $currency }}{{ $details->balance ?? $invoice->total }}</p>
                    @else
                        <h2 class="mt-1 font-headline text-headline-md text-on-surface">{{ $invoice->status }}</h2>
                        <p class="mt-2 text-body-sm text-on-surface-variant">This invoice does not have an outstanding balance.</p>
                    @endif
                </div>

                @if ($invoice->isOutstanding())
                    <form id="mpesa-payment-form" method="POST" action="{{ route('billing.invoices.pay.initiate', ['invoice' => $invoice->id]) }}" class="mt-5 space-y-3">
                        @csrf
                        <input type="hidden" name="gateway" value="mpesa">

                        <div class="flex flex-col gap-1.5">
                            <label for="mpesa-phone" class="font-label text-label-lg text-on-surface">M-Pesa phone number</label>
                            <input
                                id="mpesa-phone"
                                name="phone"
                                type="tel"
                                value="{{ old('phone', $user->phonenumber) }}"
                                required
                                inputmode="tel"
                                autocomplete="tel"
                                placeholder="2547XXXXXXXX"
                                aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}"
                                aria-describedby="mpesa-phone-hint{{ $errors->has('phone') ? ' mpesa-phone-error' : '' }}"
                                @class([
                                    'block min-h-11 w-full rounded border bg-surface-container-lowest px-3 py-2 font-label text-body-md text-on-surface placeholder:text-on-surface-variant/60 focus-visible:outline-none focus-visible:ring-2 sm:text-body-sm',
                                    'border-error focus-visible:border-error focus-visible:ring-error' => $errors->has('phone'),
                                    'border-outline-variant focus-visible:border-primary focus-visible:ring-primary' => ! $errors->has('phone'),
                                ])
                            >
                            <p id="mpesa-phone-hint" class="text-body-sm text-on-surface-variant">Enter the phone number that should receive the STK Push prompt. Numbers starting with 07 are converted to 254 automatically.</p>
                            @if ($errors->has('phone'))
                                <p id="mpesa-phone-error" class="text-body-sm text-error">{{ $errors->first('phone') }}</p>
                            @endif
                        </div>

                        <x-ui.button type="submit" class="w-full" icon="payments">Pay with M-Pesa</x-ui.button>
                    </form>

                    <div class="my-5 flex items-center gap-3" aria-hidden="true">
                        <span class="h-px flex-1 bg-outline-variant"></span>
                        <span class="font-label text-label-md uppercase tracking-wide text-on-surface-variant">or</span>
                        <span class="h-px flex-1 bg-outline-variant"></span>
                    </div>

                    <form method="POST" action="{{ route('billing.invoices.pay.initiate', ['invoice' => $invoice->id]) }}">
                        @csrf
                        <input type="hidden" name="gateway" value="paystack">
                        <x-ui.button type="submit" variant="secondary" class="w-full" icon="credit_card">Pay with Card</x-ui.button>
                        <p class="mt-2 text-center text-body-sm text-on-surface-variant">Secure card checkout via Paystack.</p>
                    </form>
                @endif

                <div class="mt-5 flex gap-3 border-t border-outline-variant pt-4">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-surface-container-low text-on-surface-variant">
                        <x-ui.icon name="lock" :size="16" />
                    </span>
                    <p class="text-body-sm text-on-surface-variant">Payments are processed in a secure, encrypted environment.</p>
                </div>
            </section>
        </aside>
    </div>

    <script @if ($cspNonce) nonce="{{ $cspNonce }}" @endif>
        document.getElementById('print-invoice-button')?.addEventListener('click', () => window.print());
    </script>
</x-layouts::portal>
