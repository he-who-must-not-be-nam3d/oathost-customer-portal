<?php

namespace App\Integrations\WHMCS\Payments\DTOs;

final readonly class PaymentStatusRequest
{
    public function __construct(
        public int $invoiceId,
        public int $clientId,
        public string $gateway,
        public string $reference,
    ) {}
}
