<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;
use JsonException;

final readonly class CallbackResponse
{
    private const MAX_BODY_BYTES = 65536;

    /**
     * @param  array<string, string>  $headers
     */
    private function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {
        if ($status < 100 || $status > 599 || strlen($body) > self::MAX_BODY_BYTES) {
            throw new InvalidArgumentException('The callback response is invalid.');
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    public static function text(string $body = 'OK', int $status = 200, array $headers = []): self
    {
        $normalized = self::normalizeHeaders($headers);

        if (! isset($normalized['content-type'])) {
            $normalized['content-type'] = 'text/plain; charset=utf-8';
        }

        return new self($status, $normalized, $body);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public static function json(array $payload, int $status = 200, array $headers = []): self
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw new InvalidArgumentException('The callback JSON response could not be encoded.');
        }

        $normalized = self::normalizeHeaders($headers);

        if (! isset($normalized['content-type'])) {
            $normalized['content-type'] = 'application/json; charset=utf-8';
        }

        return new self($status, $normalized, $body);
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            if (! preg_match('/^[A-Za-z0-9-]+$/', $name) || preg_match('/[\r\n]/', $value)) {
                throw new InvalidArgumentException('The callback response contains an invalid header.');
            }

            $normalized[strtolower($name)] = $value;
        }

        return $normalized;
    }
}
