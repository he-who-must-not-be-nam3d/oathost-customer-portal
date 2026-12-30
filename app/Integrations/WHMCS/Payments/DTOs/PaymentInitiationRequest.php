<?php

namespace App\Integrations\WHMCS\Payments\DTOs;

final readonly class PaymentInitiationRequest
{
    /**
     * @param  array<int, string>  $channels
     */
    public function __construct(
        public int $invoiceId,
        public int $clientId,
        public string $gateway,
        public string $returnUrl,
        public string $cancelUrl,
        public string $idempotencyKey,
        public ?string $phone = null,
        public array $channels = [],
    ) {}
}
