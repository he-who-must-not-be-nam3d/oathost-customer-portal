<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;

final readonly class CallbackRequest
{
    private const MAX_BODY_BYTES = 1048576;

    /** @var array<string, string> */
    public array $headers;

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $post
     */
    public function __construct(
        public string $gateway,
        public string $method,
        public array $query,
        array $headers,
        public string $body,
        public array $post,
        public string $clientIp = '',
    ) {
        if (! UrlPolicy::isGatewaySlug($gateway) || ! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'], true) || strlen($body) > self::MAX_BODY_BYTES) {
            throw PaymentException::callbackRejected();
        }

        $normalizedHeaders = [];

        foreach ($headers as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $normalizedHeaders[strtolower($name)] = $value;
            }
        }

        $this->headers = $normalizedHeaders;
    }

    /**
     * @param  array<string, mixed>  $server
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $post
     */
    public static function fromServer(array $server, array $query, array $post, string $rawBody): self
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (! is_string($key) || ! is_string($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[strtolower(str_replace('_', '-', $key))] = $value;
            }
        }

        $gateway = is_string($query['gateway'] ?? null) ? strtolower($query['gateway']) : '';
        $method = is_string($server['REQUEST_METHOD'] ?? null) ? strtoupper($server['REQUEST_METHOD']) : 'GET';
        $clientIp = is_string($server['REMOTE_ADDR'] ?? null) ? trim($server['REMOTE_ADDR']) : '';

        return new self($gateway, $method, $query, $headers, $rawBody, $post, $clientIp);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
