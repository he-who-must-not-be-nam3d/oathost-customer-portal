<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;

final readonly class InitiationContext
{
    public function __construct(
        public int $invoiceId,
        public int $clientId,
        public string $gateway,
        public string $amount,
        public string $currency,
        public string $invoiceStatus,
        public string $returnUrl,
        public string $cancelUrl,
        public string $callbackUrl,
        public string $idempotencyKey,
    ) {
        if ($invoiceId <= 0 || $clientId <= 0 || ! UrlPolicy::isGatewaySlug($gateway)) {
            throw new InvalidArgumentException('The payment initiation context is invalid.');
        }

        if (
            $amount === ''
            || $currency === ''
            || $invoiceStatus === ''
            || ! UrlPolicy::isHttpUrl($returnUrl)
            || ! UrlPolicy::isHttpUrl($cancelUrl)
            || ! UrlPolicy::isHttpUrl($callbackUrl)
            || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $idempotencyKey)
        ) {
            throw new InvalidArgumentException('The payment initiation context is invalid.');
        }
    }
}
