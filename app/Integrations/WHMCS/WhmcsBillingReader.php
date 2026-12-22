<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\InvoiceDetails;
use App\Integrations\WHMCS\DTOs\InvoicePage;
use App\Integrations\WHMCS\DTOs\InvoiceSearchResult;

class WhmcsBillingReader
{
    private const STATUSES = ['Unpaid', 'Paid', 'Cancelled', 'Refunded', 'Overdue', 'Payment Pending'];

    private const PAGE_SIZE = 100;

    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    public function invoicePage(int $clientId, int $offset = 0, int $limit = 25, ?string $status = null): InvoicePage
    {
        $this->assertCustomer($clientId);
        $this->assertStatus($status);

        $data = $this->getInvoiceList($clientId, max(0, $offset), max(1, min($limit, self::PAGE_SIZE)), $status);
        $invoices = $this->mapper->invoices($data);
        $total = $data['totalresults'] ?? count($invoices);

        if (! is_numeric($total) || (int) $total < count($invoices)) {
            throw WhmcsApiException::invalidResponse('GetInvoices', 'total results');
        }

        return new InvoicePage($invoices, (int) $total);
    }

    public function searchInvoices(int $clientId, string $query, ?string $status = null, int $maxResults = 1000): InvoiceSearchResult
    {
        $this->assertCustomer($clientId);
        $this->assertStatus($status);

        $query = mb_strtolower(trim($query));
        $maxResults = max(self::PAGE_SIZE, min($maxResults, 5000));
        $invoices = [];
        $reportedTotal = 0;
        $offset = 0;

        do {
            $limit = min(self::PAGE_SIZE, $maxResults - $offset);
            $data = $this->getInvoiceList($clientId, $offset, $limit, $status);
            $page = $this->mapper->invoices($data);
            $reportedTotal = is_numeric($data['totalresults'] ?? null) ? (int) $data['totalresults'] : count($page);

            foreach ($page as $invoice) {
                $searchable = mb_strtolower(implode(' ', [
                    (string) $invoice->id,
                    $invoice->number,
                    $invoice->status,
                    $invoice->date?->toDateString() ?? '',
                    $invoice->dueDate?->toDateString() ?? '',
                    $invoice->total,
                ]));

                if ($query === '' || str_contains($searchable, $query)) {
                    $invoices[$invoice->id] = $invoice;
                }
            }

            $offset += count($page);
        } while ($page !== [] && $offset < $reportedTotal && $offset < $maxResults);

        $invoices = array_values($invoices);
        $truncated = $reportedTotal > $offset;

        return new InvoiceSearchResult($invoices, count($invoices), $truncated);
    }

    public function invoice(int $clientId, int $invoiceId): ?InvoiceDetails
    {
        $this->assertCustomer($clientId);

        if ($invoiceId <= 0) {
            throw WhmcsApiException::invalidResponse('GetInvoice', 'invoice ID');
        }

        $data = $this->api->callOrFail('GetInvoice', ['invoiceid' => $invoiceId]);
        $responseClientId = $data['userid'] ?? null;

        if (is_numeric($responseClientId) && (int) $responseClientId !== $clientId) {
            return null;
        }

        $details = $this->mapper->invoiceDetails($data);

        if ($details->invoice->id !== $invoiceId) {
            throw WhmcsApiException::invalidResponse('GetInvoice', 'invoice ID match');
        }

        return $details;
    }

    private function getInvoiceList(int $clientId, int $offset, int $limit, ?string $status): array
    {
        $parameters = [
            'userid' => $clientId,
            'limitstart' => $offset,
            'limitnum' => $limit,
            'orderby' => 'id',
            'order' => 'desc',
        ];

        if ($status !== null) {
            $parameters['status'] = $status;
        }

        return $this->api->callOrFail('GetInvoices', $parameters);
    }

    private function assertCustomer(int $clientId): void
    {
        if ($clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetInvoices', 'customer ID');
        }
    }

    private function assertStatus(?string $status): void
    {
        if ($status !== null && ! in_array($status, self::STATUSES, true)) {
            throw WhmcsApiException::invalidResponse('GetInvoices', 'invoice status');
        }
    }
}
