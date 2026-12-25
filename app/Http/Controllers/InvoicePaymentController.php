<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\WhmcsBillingReader;
use App\Integrations\WHMCS\WhmcsPaymentReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class InvoicePaymentController extends Controller
{
    public function __construct(
        private WhmcsBillingReader $billing,
        private WhmcsPaymentReader $payments,
    ) {}

    public function __invoke(int $invoice): View|RedirectResponse|Response
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        try {
            $details = $this->billing->invoice($user->whmcs_customer_id, $invoice);
        } catch (Throwable $exception) {
            Log::warning('Customer invoice payment options could not be loaded.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return response()->view('billing.invoices.unavailable', status: 503);
        }

        abort_if($details === null, 404);

        $methods = [];
        $methodsError = false;

        if ($details->invoice->isOutstanding()) {
            try {
                $methods = $this->payments->methods();
            } catch (Throwable $exception) {
                Log::warning('Available WHMCS payment methods could not be loaded for an invoice.', [
                    'user_id' => $user->getKey(),
                    'invoice_id' => $invoice,
                    'exception' => $exception::class,
                ]);

                $methodsError = true;
            }
        }

        return view('billing.invoices.pay', compact('details', 'methods', 'methodsError'));
    }
}
