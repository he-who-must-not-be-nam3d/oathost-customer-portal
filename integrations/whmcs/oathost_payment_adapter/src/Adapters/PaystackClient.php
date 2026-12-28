<?php

namespace Oathost\WhmcsPaymentAdapter\Adapters;

use Closure;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Throwable;

final class PaystackClient
{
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

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, string $secretKey, ?array $payload = null): array
    {
        if (! in_array($method, ['GET', 'POST'], true) || ! str_starts_with($path, '/') || $secretKey === '') {
            throw PaymentException::gatewayFailure();
        }

        $body = null;

        if ($payload !== null) {
            try {
                $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } catch (Throwable $exception) {
                throw PaymentException::gatewayFailure($exception);
            }
        }

        try {
            $response = ($this->transport)(
                $method,
                'https://api.paystack.co'.$path,
                [
                    'Authorization' => 'Bearer '.$secretKey,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                $body,
                5,
                15,
            );
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ! is_int($response['status'] ?? null) || ! is_string($response['body'] ?? null)) {
            throw PaymentException::gatewayFailure();
        }

        try {
            $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw PaymentException::gatewayFailure();
        }

        if (
            $response['status'] < 200
            || $response['status'] >= 300
            || ! is_array($decoded)
            || ($decoded['status'] ?? null) !== true
            || ! is_array($decoded['data'] ?? null)
        ) {
            throw PaymentException::gatewayFailure();
        }

        return $decoded['data'];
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
