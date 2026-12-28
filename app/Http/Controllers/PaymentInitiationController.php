<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationRequest;
use App\Integrations\WHMCS\Payments\Enums\PaymentActionType;
use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\PaymentAdapterContract;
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

        $validated = $request->validate([
            'gateway' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_]{0,63}$/'],
        ], [
            'gateway.*' => 'The selected payment method is invalid.',
        ]);
        $gateway = $validated['gateway'];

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
                ->route('billing.invoices.pay', ['invoice' => $invoice])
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
                ->route('billing.invoices.pay', ['invoice' => $invoice])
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
                ->route('billing.invoices.pay', ['invoice' => $invoice])
                ->withErrors(['gateway' => 'The selected payment method is not available for this invoice.']);
        }

        try {
            $result = $this->adapter->initiate(new PaymentInitiationRequest(
                invoiceId: $details->invoice->id,
                clientId: $user->whmcs_customer_id,
                gateway: $method->module,
                returnUrl: route('payments.return', ['invoice' => $invoice]),
                cancelUrl: route('payments.cancel', ['invoice' => $invoice]),
                idempotencyKey: (string) Str::uuid(),
            ));
        } catch (Throwable $exception) {
            Log::warning('Payment initiation failed before a handoff was available.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return redirect()
                ->route('billing.invoices.pay', ['invoice' => $invoice])
                ->withErrors(['gateway' => 'Payment could not be started right now. Please try again later.']);
        }

        $this->attempts->put($user, $invoice, $method->module, $result);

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
}
