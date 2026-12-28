<?php

namespace App\Integrations\WHMCS\Payments;

use RuntimeException;
use Throwable;

class PaymentAdapterException extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self('WHMCS payment adapter is not configured.');
    }

    public static function insecureEndpoint(): self
    {
        return new self('WHMCS payment adapter must use an HTTPS endpoint.');
    }

    public static function invalidRequest(): self
    {
        return new self('Payment adapter request is invalid.');
    }

    public static function fromConnectionFailure(string $action, Throwable $previous): self
    {
        return new self(sprintf('WHMCS payment adapter %s could not be reached.', $action), 0, $previous);
    }

    public static function requestFailed(string $action, int $status): self
    {
        return new self(sprintf('WHMCS payment adapter %s returned HTTP %d.', $action, $status));
    }

    public static function invalidResponse(string $action, string $field): self
    {
        return new self(sprintf('WHMCS payment adapter %s returned an invalid %s.', $action, $field));
    }
}
