<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\InvoicePdf;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WhmcsInvoicePdfReader
{
    private const MAX_PDF_BYTES = 10485760;

    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsBillingReader $billing,
        private WhmcsUrlBuilder $urls,
    ) {}

    public function read(int $clientId, int $invoiceId): ?InvoicePdf
    {
        if ($clientId <= 0 || $invoiceId <= 0) {
            return null;
        }

        $details = $this->billing->invoice($clientId, $invoiceId);

        if ($details === null) {
            return null;
        }

        $baseUrl = $this->urls->baseUrl();

        if ($baseUrl === null) {
            throw new WhmcsApiException('WHMCS invoice downloads are not configured.');
        }

        $sso = $this->api->callOrFail('CreateSsoToken', [
            'client_id' => $clientId,
            'destination' => 'clientarea:invoices',
        ]);
        $redirectUrl = $sso['redirect_url'] ?? null;

        if (! is_string($redirectUrl) || ! str_starts_with($redirectUrl, $baseUrl.'/')) {
            throw WhmcsApiException::invalidResponse('CreateSsoToken', 'redirect URL');
        }

        $cookies = new CookieJar;
        $timeout = max(1, (int) config('whmcs.timeout', 15));
        $connectTimeout = min($timeout, max(1, (int) config('whmcs.connect_timeout', 5)));

        try {
            Http::withOptions(['cookies' => $cookies])
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($redirectUrl)
                ->throw();

            $response = Http::withOptions(['cookies' => $cookies])
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($baseUrl.'/dl.php?type=i&id='.$invoiceId)
                ->throw();
        } catch (ConnectionException $exception) {
            throw WhmcsApiException::fromConnectionFailure('invoice download', $exception);
        }

        $content = $response->body();

        if ($content === '' || strlen($content) > self::MAX_PDF_BYTES || ! str_starts_with($content, '%PDF-')) {
            throw new WhmcsApiException('WHMCS returned an invalid invoice PDF.');
        }

        return new InvoicePdf(
            filename: 'invoice-'.$invoiceId.'.pdf',
            content: $content,
        );
    }
}
