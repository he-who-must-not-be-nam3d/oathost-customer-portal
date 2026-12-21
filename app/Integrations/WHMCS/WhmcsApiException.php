<?php

namespace App\Integrations\WHMCS;

use RuntimeException;
use Throwable;

class WhmcsApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(array $response, string $action): self
    {
        $message = $response['message'] ?? 'Unknown WHMCS API error';

        return new self(sprintf('WHMCS %s failed: %s', $action, $message));
    }

    public static function fromConnectionFailure(string $action, Throwable $previous): self
    {
        return new self(sprintf('WHMCS %s could not be reached.', $action), 0, $previous);
    }

    public static function invalidResponse(string $action, string $field): self
    {
        return new self(sprintf('WHMCS %s returned an invalid %s.', $action, $field));
    }
}
