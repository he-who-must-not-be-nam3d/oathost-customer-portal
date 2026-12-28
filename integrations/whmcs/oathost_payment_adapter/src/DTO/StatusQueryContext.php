<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;

final readonly class StatusQueryContext
{
    public function __construct(
        public int $invoiceId,
        public int $clientId,
        public string $gateway,
        public string $reference,
    ) {
        if (
            $invoiceId <= 0
            || $clientId <= 0
            || ! UrlPolicy::isGatewaySlug($gateway)
            || $reference === ''
            || strlen($reference) > 191
            || preg_match('/[\x00-\x1F\x7F]/', $reference)
        ) {
            throw new InvalidArgumentException('The payment status context is invalid.');
        }
    }
}
