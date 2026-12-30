<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationRequest;
use App\Integrations\WHMCS\Payments\Enums\PaymentActionType;
use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\PaymentAdapterContract;
use App\Integrations\WHMCS\Payments\PaymentAdapterException;
use App\Integrations\WHMCS\Payments\PaymentAttemptStore;
use App\Integrations\WHMCS\WhmcsBillingReader;
use App\Integrations\WHMCS\WhmcsPaymentReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PaymentInitiationController extends Controller
{
    public function __construct(
        private WhmcsBillingReader $billing,
        private WhmcsPaymentReader $payments,
        private PaymentAdapterContract $adapter,
        private PaymentAttemptStore $attempts,
    ) {}

    public function __invoke(Request $request, int $invoice): RedirectResponse|Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        if ($request->input('gateway') === 'mpesa') {
            $requestPhone = $request->input('phone');

            if (is_string($requestPhone) && trim($requestPhone) !== '') {
                $request->merge(['phone' => $this->sanitizeMpesaPhone($requestPhone)]);
            }
        }

        $validated = $request->validate([
            'gateway' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_]{0,63}$/'],
            'phone' => ['nullable', 'required_if:gateway,mpesa', 'string', 'max:15', 'regex:/^254[17]\d{8}$/'],
        ], [
            'gateway.*' => 'The selected payment method is invalid.',
            'phone.*' => 'Enter a valid Kenyan M-Pesa number, for example 0712345678.',
        ]);
        $gateway = $validated['gateway'];
        $phone = $gateway === 'mpesa' ? (string) $validated['phone'] : null;

        try {
            $details = $this->billing->invoice($user->whmcs_customer_id, $invoice);
        } catch (Throwable $exception) {
            Log::warning('Payment initiation could not load the owned invoice.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return response()->view('billing.invoices.unavailable', status: 503);
        }

        abort_if($details === null, 404);

        if (! $details->invoice->isOutstanding()) {
            return redirect()
                ->route('billing.invoices.show', ['invoice' => $invoice])
                ->withErrors(['gateway' => 'This invoice does not have an outstanding balance.']);
        }

        try {
            $methods = $this->payments->methods();
        } catch (Throwable $exception) {
            Log::warning('Payment initiation could not load active payment methods.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return redirect()
                ->route('billing.invoices.show', ['invoice' => $invoice])
                ->withErrors(['gateway' => 'Payment methods could not be loaded right now. Please try again later.']);
        }

        $method = null;

        foreach ($methods as $candidate) {
            if ($candidate->module === $gateway) {
                $method = $candidate;
                break;
            }
        }

        if ($method === null) {
            return redirect()
                ->route('billing.invoices.show', ['invoice' => $invoice])
                ->withErrors(['gateway' => 'The selected payment method is not available for this invoice.']);
        }

        $paystackChannels = $method->module === 'paystack'
            ? config('payments.paystack.channels', [])
            : [];

        try {
            $result = $this->adapter->initiate(new PaymentInitiationRequest(
                invoiceId: $details->invoice->id,
                clientId: $user->whmcs_customer_id,
                gateway: $method->module,
                returnUrl: route('payments.return', ['invoice' => $invoice]),
                cancelUrl: route('payments.cancel', ['invoice' => $invoice]),
                idempotencyKey: (string) Str::uuid(),
                phone: $phone,
                channels: is_array($paystackChannels) ? array_values($paystackChannels) : [],
            ));
        } catch (Throwable $exception) {
            $rateLimited = $exception instanceof PaymentAdapterException && $exception->isRateLimited();

            Log::warning('Payment initiation failed before a handoff was available.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'gateway' => $method->module,
                'rate_limited' => $rateLimited,
                'exception' => $exception::class,
            ]);

            return redirect()
                ->route('billing.invoices.show', ['invoice' => $invoice])
                ->withErrors(['gateway' => $rateLimited
                    ? 'M-Pesa is receiving too many requests right now. Wait a few seconds and try again.'
                    : 'Payment could not be started right now. Please try again later.']);
        }

        $this->attempts->put($user, $invoice, $method->module, $result);

        if (
            $method->module === 'mpesa'
            && $result->status === PaymentStatus::Pending
            && $result->action->type !== PaymentActionType::Redirect
        ) {
            $this->attempts->startStkPolling($user, $invoice, $result->action->message ?? $result->message);

            return redirect()->route('billing.invoices.show', ['invoice' => $invoice]);
        }

        return match ($result->action->type) {
            PaymentActionType::Redirect => redirect()->away($result->action->url),
            PaymentActionType::AwaitCustomer => redirect()->route('payments.pending', ['invoice' => $invoice]),
            PaymentActionType::None => match ($result->status) {
                PaymentStatus::Completed => redirect()->route('payments.return', ['invoice' => $invoice]),
                PaymentStatus::Pending => redirect()->route('payments.pending', ['invoice' => $invoice]),
                PaymentStatus::Failed, PaymentStatus::Cancelled => redirect()->route('payments.cancel', ['invoice' => $invoice]),
            },
        };
    }

    private function sanitizeMpesaPhone(string $phone): string
    {
        $phone = ltrim((string) preg_replace('/[\s\-()]+/', '', trim($phone)), '+');

        if (preg_match('/^0([17]\d{8})$/', $phone, $matches)) {
            return '254'.$matches[1];
        }

        if (preg_match('/^([17]\d{8})$/', $phone, $matches)) {
            return '254'.$matches[1];
        }

        return $phone;
    }
}
