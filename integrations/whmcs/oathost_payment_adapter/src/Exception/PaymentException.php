<?php

namespace Oathost\WhmcsPaymentAdapter\Exception;

use RuntimeException;
use Throwable;

final class PaymentException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly int $status,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidRequest(): self
    {
        return new self('Invalid payment request.', 422);
    }

    public static function invoiceNotFound(): self
    {
        return new self('Invoice not found.', 404);
    }

    public static function invoiceNotPayable(): self
    {
        return new self('This invoice cannot be paid.', 409);
    }

    public static function gatewayUnavailable(): self
    {
        return new self('Payment gateway is not available.', 422);
    }

    public static function unsupportedGateway(): self
    {
        return new self('Payment gateway is not supported.', 422);
    }

    public static function callbackRejected(): self
    {
        return new self('Invalid payment callback.', 400);
    }

    public static function callbackNotConfigured(): self
    {
        return new self('Payment callback URL is not configured.', 503);
    }

    public static function notConfigured(): self
    {
        return new self('Payment adapter is not configured.', 503);
    }

    public static function gatewayFailure(?Throwable $previous = null): self
    {
        return new self('Payment gateway request failed.', 502, $previous);
    }

    public static function rateLimited(): self
    {
        return new self('Payment gateway is receiving too many requests. Please wait a moment and try again.', 429);
    }
}
