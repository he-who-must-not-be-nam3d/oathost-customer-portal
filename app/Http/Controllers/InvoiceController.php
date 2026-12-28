<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\InvoiceSearchResult;
use App\Integrations\WHMCS\Payments\PaymentAttemptStore;
use App\Integrations\WHMCS\WhmcsBillingReader;
use App\Integrations\WHMCS\WhmcsInvoicePdfReader;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class InvoiceController extends Controller
{
    private const PAGE_SIZE = 25;

    private const STATUSES = ['Unpaid', 'Paid', 'Cancelled', 'Refunded', 'Overdue', 'Payment Pending'];

    public function __construct(
        private WhmcsBillingReader $billing,
        private WhmcsInvoicePdfReader $pdfs,
        private PaymentAttemptStore $attempts,
    ) {}

    public function index(Request $request): View|RedirectResponse|JsonResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $status = $validated['status'] ?? null;
        $query = trim((string) ($validated['q'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);

        try {
            if ($query !== '') {
                $result = $this->billing->searchInvoices($user->whmcs_customer_id, $query, $status);
                $invoices = $this->searchPaginator($result, $page, $request);
                $searchTruncated = $result->truncated;
            } else {
                $invoicePage = $this->billing->invoicePage(
                    clientId: $user->whmcs_customer_id,
                    offset: ($page - 1) * self::PAGE_SIZE,
                    limit: self::PAGE_SIZE,
                    status: $status,
                );
                $invoices = new Paginator(
                    items: $invoicePage->invoices,
                    total: $invoicePage->total,
                    perPage: self::PAGE_SIZE,
                    currentPage: $page,
                    options: ['path' => $request->url(), 'query' => $request->query()],
                );
                $searchTruncated = false;
            }

            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer invoice list could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $invoices = new Paginator([], 0, self::PAGE_SIZE, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);
            $searchTruncated = false;
            $loadError = true;
        }

        $viewData = compact('invoices', 'status', 'query', 'searchTruncated', 'loadError');

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('billing.invoices.index-results', $viewData)->render(),
            ]);
        }

        return view('billing.invoices.index', $viewData);
    }

    public function show(int $invoice): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $details = $this->billing->invoice($user->whmcs_customer_id, $invoice);
        } catch (Throwable $exception) {
            Log::warning('Customer invoice details could not be loaded.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return response()->view('billing.invoices.unavailable', status: 503);
        }

        abort_if($details === null, 404);

        return view('billing.invoices.show', [
            'details' => $details,
            'stkPolling' => $this->attempts->stkPolling($user, $invoice),
        ]);
    }

    public function download(int $invoice): Response|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $pdf = $this->pdfs->read($user->whmcs_customer_id, $invoice);
        } catch (Throwable $exception) {
            Log::warning('Customer invoice PDF could not be downloaded.', [
                'user_id' => $user->getKey(),
                'invoice_id' => $invoice,
                'exception' => $exception::class,
            ]);

            return response()->view('billing.invoices.unavailable', status: 503);
        }

        abort_if($pdf === null, 404);

        return response($pdf->content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function searchPaginator(InvoiceSearchResult $result, int $page, Request $request): LengthAwarePaginator
    {
        return new Paginator(
            items: array_slice($result->invoices, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            total: $result->total,
            perPage: self::PAGE_SIZE,
            currentPage: $page,
            options: ['path' => $request->url(), 'query' => $request->query()],
        );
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
