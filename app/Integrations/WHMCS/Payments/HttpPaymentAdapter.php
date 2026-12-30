<?php

namespace App\Integrations\WHMCS\Payments;

use App\Integrations\WHMCS\Payments\DTOs\PaymentAction;
use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationRequest;
use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationResult;
use App\Integrations\WHMCS\Payments\DTOs\PaymentStatusRequest;
use App\Integrations\WHMCS\Payments\DTOs\PaymentStatusResult;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

class HttpPaymentAdapter implements PaymentAdapterContract
{
    public function initiate(PaymentInitiationRequest $request): PaymentInitiationResult
    {
        $this->assertInitiationRequest($request);

        $payload = [
            'invoice_id' => $request->invoiceId,
            'client_id' => $request->clientId,
            'gateway' => $request->gateway,
            'return_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
            'idempotency_key' => $request->idempotencyKey,
        ];

        if ($request->phone !== null) {
            $payload['phone'] = $request->phone;
        }

        if ($request->channels !== []) {
            $payload['channels'] = array_values($request->channels);
        }

        return PaymentInitiationResult::fromArray($this->send('initiate', $payload));
    }

    public function status(PaymentStatusRequest $request): PaymentStatusResult
    {
        $this->assertStatusRequest($request);

        return PaymentStatusResult::fromArray($this->send('status', [
            'invoice_id' => $request->invoiceId,
            'client_id' => $request->clientId,
            'gateway' => $request->gateway,
            'reference' => $request->reference,
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function send(string $action, array $payload): array
    {
        [$url, $secret, $connectTimeout, $timeout] = $this->configuration();

        try {
            $body = json_encode(['action' => $action, ...$payload], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            throw PaymentAdapterException::invalidRequest();
        }

        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp."\n".$body, $secret);

        try {
            $response = Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->withoutRedirecting()
                ->acceptJson()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Oathost-Timestamp' => $timestamp,
                    'X-Oathost-Signature' => $signature,
                ])
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (Throwable $exception) {
            throw PaymentAdapterException::fromConnectionFailure($action, $exception);
        }

        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || ($data['result'] ?? null) !== 'success' || ! is_array($data['data'] ?? null)) {
            throw PaymentAdapterException::requestFailed($action, $response->status());
        }

        return $data['data'];
    }

    /**
     * @return array{string, string, int, int}
     */
    private function configuration(): array
    {
        $url = trim((string) config('payments.adapter.url', ''));
        $secret = (string) config('payments.adapter.secret', '');
        $allowHttp = (bool) config('payments.adapter.allow_http', false);

        if ($secret === '' || trim($secret) === '' || $url === '') {
            throw PaymentAdapterException::notConfigured();
        }

        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';

        if (! is_array($parts) || ! in_array($scheme, ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw PaymentAdapterException::notConfigured();
        }

        if ($scheme === 'http' && (! $allowHttp || ! app()->environment(['local', 'testing']))) {
            throw PaymentAdapterException::insecureEndpoint();
        }

        $timeout = max(1, (int) config('payments.adapter.timeout', 15));
        $connectTimeout = min($timeout, max(1, (int) config('payments.adapter.connect_timeout', 5)));

        return [$url, $secret, $connectTimeout, $timeout];
    }

    private function assertInitiationRequest(PaymentInitiationRequest $request): void
    {
        if (
            $request->invoiceId <= 0
            || $request->clientId <= 0
            || ! $this->isValidGateway($request->gateway)
            || ! PaymentAction::isValidUrl($request->returnUrl)
            || ! PaymentAction::isValidUrl($request->cancelUrl)
            || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $request->idempotencyKey)
            || ($request->phone !== null && ! preg_match('/^\+?[0-9\s\-()]{7,40}$/', $request->phone))
            || ! $this->areValidChannels($request->channels)
        ) {
            throw PaymentAdapterException::invalidRequest();
        }
    }

    /**
     * @param  array<int, string>  $channels
     */
    private function areValidChannels(array $channels): bool
    {
        if (! array_is_list($channels) || count($channels) > 10) {
            return false;
        }

        foreach ($channels as $channel) {
            if (! is_string($channel) || preg_match('/^[a-z][a-z0-9_]{0,31}$/', $channel) !== 1) {
                return false;
            }
        }

        return true;
    }

    private function assertStatusRequest(PaymentStatusRequest $request): void
    {
        if (
            $request->invoiceId <= 0
            || $request->clientId <= 0
            || ! $this->isValidGateway($request->gateway)
            || $request->reference === ''
            || strlen($request->reference) > 191
            || preg_match('/[\x00-\x1F\x7F]/', $request->reference)
        ) {
            throw PaymentAdapterException::invalidRequest();
        }
    }

    private function isValidGateway(string $gateway): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_]{0,63}$/', $gateway) === 1;
    }
}
