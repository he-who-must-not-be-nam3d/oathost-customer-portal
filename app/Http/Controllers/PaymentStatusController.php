<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\Payments\DTOs\PaymentStatusRequest;
use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\PaymentAdapterContract;
use App\Integrations\WHMCS\Payments\PaymentAttemptStore;
use App\Integrations\WHMCS\WhmcsBillingReader;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentStatusController extends Controller
{
    public function __construct(
        private WhmcsBillingReader $billing,
        private PaymentAdapterContract $adapter,
        private PaymentAttemptStore $attempts,
    ) {}

    public function __invoke(Request $request, int $invoice): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return response()->json([
                'state' => 'failed',
                'message' => 'Sign in to check this payment.',
            ], 403);
        }

        try {
            $details = $this->billing->invoice($user->whmcs_customer_id, $invoice);
        } catch (Throwable $exception) {
            Log::warning('Payment status check could not load the owned invoice.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return response()->json([
                'state' => 'pending',
                'message' => 'We could not check the payment status right now. We will try again shortly.',
                'poll_after_seconds' => 5,
            ]);
        }

        if ($details === null) {
            $this->attempts->clearStkPolling($user);

            return response()->json([
                'state' => 'failed',
                'message' => 'This invoice could not be found.',
            ], 404);
        }

        $invoiceStatus = strtolower($details->invoice->status);

        if ($invoiceStatus === 'paid') {
            return $this->completed($user, $invoice);
        }

        if ($invoiceStatus === 'cancelled') {
            $this->attempts->clearStkPolling($user);

            return response()->json([
                'state' => 'failed',
                'message' => 'This invoice was cancelled before payment was confirmed.',
            ]);
        }

        if ($invoiceStatus === 'refunded') {
            $this->attempts->clearStkPolling($user);

            return response()->json([
                'state' => 'failed',
                'message' => 'This payment was refunded.',
            ]);
        }

        $attempt = $this->attempts->get($user, $invoice);

        if ($attempt === null) {
            $this->attempts->clearStkPolling($user);

            return response()->json([
                'state' => 'failed',
                'message' => 'No active M-Pesa request was found. Please try again.',
            ]);
        }

        try {
            $result = $this->adapter->status(new PaymentStatusRequest(
                invoiceId: $invoice,
                clientId: $user->whmcs_customer_id,
                gateway: $attempt['gateway'],
                reference: $attempt['reference'],
            ));
        } catch (Throwable $exception) {
            Log::warning('Payment status check could not be completed.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'gateway' => $attempt['gateway'],
                'exception' => $exception::class,
            ]);

            return response()->json([
                'state' => 'pending',
                'message' => 'We could not check the payment status right now. We will try again shortly.',
                'poll_after_seconds' => 5,
            ]);
        }

        return match ($result->status) {
            PaymentStatus::Completed => $this->completed($user, $invoice),
            PaymentStatus::Failed, PaymentStatus::Cancelled => $this->failed($user, $result->message),
            PaymentStatus::Pending => response()->json([
                'state' => 'pending',
                'message' => $result->message ?: 'Waiting for Safaricom to confirm your payment.',
                'poll_after_seconds' => 5,
            ]),
        };
    }

    private function completed(User $user, int $invoice): JsonResponse
    {
        $this->attempts->clearStkPolling($user);

        return response()->json([
            'state' => 'completed',
            'message' => 'Payment received successfully. Redirecting to your receipt…',
            'redirect_url' => route('payments.return', ['invoice' => $invoice]),
        ]);
    }

    private function failed(User $user, ?string $message): JsonResponse
    {
        $this->attempts->clearStkPolling($user);

        return response()->json([
            'state' => 'failed',
            'message' => $message ?: 'The M-Pesa payment was not completed. You can try again.',
        ]);
    }
}
