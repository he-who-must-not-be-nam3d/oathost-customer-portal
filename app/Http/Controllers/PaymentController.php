<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\Invoice;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsPaymentReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class PaymentController extends Controller
{
    private const OUTSTANDING_STATUSES = ['Unpaid', 'Overdue', 'Payment Pending'];

    public function __construct(
        private WhmcsDashboardReader $dashboardReader,
        private WhmcsPaymentReader $paymentReader,
    ) {}

    public function index(): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $methods = $this->paymentReader->methods();
            $methodsError = false;
        } catch (Throwable $exception) {
            Log::warning('Available payment methods could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $methods = [];
            $methodsError = true;
        }

        try {
            $invoices = $this->outstandingInvoices($user->whmcs_customer_id);
            $invoicesError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer invoice status could not be refreshed for payments.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $invoices = [];
            $invoicesError = true;
        }

        try {
            $transactions = $this->paymentReader->transactions($user->whmcs_customer_id);
            $transactionsError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer payment transactions could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $transactions = [];
            $transactionsError = true;
        }

        return view('payments.index', compact(
            'methods',
            'methodsError',
            'invoices',
            'invoicesError',
            'transactions',
            'transactionsError',
        ));
    }

    public function refresh(): RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        return redirect()->route('payments.index')->with('status', 'Payment and invoice status was refreshed.');
    }

    /**
     * @return array<int, Invoice>
     */
    private function outstandingInvoices(int $clientId): array
    {
        $invoices = [];

        foreach (self::OUTSTANDING_STATUSES as $status) {
            foreach ($this->dashboardReader->invoices($clientId, 100, $status) as $invoice) {
                $invoices[$invoice->id] = $invoice;
            }
        }

        $invoices = array_values($invoices);
        usort($invoices, static fn (Invoice $left, Invoice $right): int => ($left->dueDate?->getTimestamp() ?? PHP_INT_MAX) <=> ($right->dueDate?->getTimestamp() ?? PHP_INT_MAX));

        return array_slice($invoices, 0, 100);
    }

    private function provisionedUser(): User|RedirectResponse
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        return $user;
    }
}
