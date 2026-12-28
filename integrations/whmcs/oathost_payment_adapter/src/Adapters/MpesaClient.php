<?php

namespace Oathost\WhmcsPaymentAdapter\Adapters;

use Closure;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Throwable;

final class MpesaClient
{
    private const SANDBOX_BASE_URL = 'https://sandbox.safaricom.co.ke';

    private const PRODUCTION_BASE_URL = 'https://api.safaricom.co.ke';

    private Closure $transport;

    /**
     * @param  null|callable(string, string, array<string, string>, ?string, int, int): array{status: int, body: string}  $transport
     */
    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport === null
            ? Closure::fromCallable($this->curlRequest(...))
            : Closure::fromCallable($transport);
    }

    public function token(string $environment, string $consumerKey, string $consumerSecret): string
    {
        $baseUrl = $this->baseUrl($environment);

        if ($consumerKey === '' || $consumerSecret === '') {
            throw PaymentException::gatewayFailure();
        }

        try {
            $response = ($this->transport)(
                'GET',
                $baseUrl.'/oauth/v1/generate?grant_type=client_credentials',
                [
                    'Authorization' => 'Basic '.base64_encode($consumerKey.':'.$consumerSecret),
                    'Accept' => 'application/json',
                ],
                null,
                4,
                7,
            );
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ! is_int($response['status'] ?? null) || ! is_string($response['body'] ?? null)) {
            throw PaymentException::gatewayFailure();
        }

        if ($response['status'] === 429) {
            throw PaymentException::rateLimited();
        }

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw PaymentException::gatewayFailure();
        }

        try {
            $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw PaymentException::gatewayFailure();
        }

        $token = is_array($decoded) && is_string($decoded['access_token'] ?? null)
            ? trim($decoded['access_token'])
            : '';

        if ($token === '') {
            throw PaymentException::gatewayFailure();
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, data: array<string, mixed>|null}
     */
    public function stkPush(string $environment, string $accessToken, array $payload): array
    {
        $baseUrl = $this->baseUrl($environment);

        if ($accessToken === '') {
            throw PaymentException::gatewayFailure();
        }

        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        try {
            $response = ($this->transport)(
                'POST',
                $baseUrl.'/mpesa/stkpush/v1/processrequest',
                [
                    'Authorization' => 'Bearer '.$accessToken,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                $body,
                4,
                7,
            );
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ! is_int($response['status'] ?? null) || ! is_string($response['body'] ?? null)) {
            throw PaymentException::gatewayFailure();
        }

        $status = $response['status'];

        if ($status < 100 || $status > 599) {
            throw PaymentException::gatewayFailure();
        }

        try {
            $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $decoded = null;
        }

        return [
            'status' => $status,
            'data' => is_array($decoded) ? $decoded : null,
        ];
    }

    private function baseUrl(string $environment): string
    {
        return match ($environment) {
            'production' => self::PRODUCTION_BASE_URL,
            'sandbox' => self::SANDBOX_BASE_URL,
            default => throw PaymentException::gatewayUnavailable(),
        };
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     */
    private function curlRequest(string $method, string $url, array $headers, ?string $body, int $connectTimeout, int $timeout): array
    {
        if (! function_exists('curl_init')) {
            throw PaymentException::gatewayFailure();
        }

        $handle = curl_init($url);

        if ($handle === false) {
            throw PaymentException::gatewayFailure();
        }

        $headerLines = [];

        foreach ($headers as $name => $value) {
            $headerLines[] = $name.': '.$value;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headerLines,
        ];

        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body ?? '';
        } else {
            $options[CURLOPT_HTTPGET] = true;
        }

        try {
            if (! curl_setopt_array($handle, $options)) {
                throw PaymentException::gatewayFailure();
            }

            $responseBody = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

            if (! is_string($responseBody) || curl_errno($handle) !== 0) {
                throw PaymentException::gatewayFailure();
            }

            return ['status' => $status, 'body' => $responseBody];
        } finally {
            curl_close($handle);
        }
    }
}
