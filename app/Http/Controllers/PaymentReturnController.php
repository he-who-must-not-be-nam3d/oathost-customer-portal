<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\Payments\PaymentAttemptStore;
use App\Integrations\WHMCS\WhmcsBillingReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class PaymentReturnController extends Controller
{
    public function __construct(
        private WhmcsBillingReader $billing,
        private PaymentAttemptStore $attempts,
    ) {}

    public function returned(int $invoice): View|RedirectResponse|Response
    {
        return $this->render($invoice, 'returned');
    }

    public function cancelled(int $invoice): View|RedirectResponse|Response
    {
        return $this->render($invoice, 'cancelled');
    }

    public function pending(int $invoice): View|RedirectResponse|Response
    {
        return $this->render($invoice, 'pending');
    }

    private function render(int $invoice, string $state): View|RedirectResponse|Response
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        try {
            $details = $this->billing->invoice($user->whmcs_customer_id, $invoice);
        } catch (Throwable $exception) {
            Log::warning('Payment return status could not be loaded.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return response()->view('billing.invoices.unavailable', status: 503);
        }

        abort_if($details === null, 404);

        $attempt = $this->attempts->get($user, $invoice);

        return view('payments.return', compact('details', 'state', 'attempt'));
    }
}
