<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class CreatedOrder
{
    public function __construct(
        public int $orderId,
        public ?int $invoiceId,
    ) {}
}
