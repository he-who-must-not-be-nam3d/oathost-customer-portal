<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class InvoiceLineItem
{
    public function __construct(
        public string $type,
        public string $description,
        public string $amount,
        public bool $taxed,
    ) {}
}
