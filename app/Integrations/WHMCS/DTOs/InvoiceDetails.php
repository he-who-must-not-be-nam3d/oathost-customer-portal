<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class InvoiceDetails
{
    /**
     * @param  array<int, InvoiceLineItem>  $items
     */
    public function __construct(
        public Invoice $invoice,
        public ?string $balance,
        public array $items,
        public ?string $subtotal = null,
        public ?string $credit = null,
        public ?string $tax = null,
        public ?string $tax2 = null,
        public ?string $taxRate = null,
        public ?string $taxRate2 = null,
        public ?CarbonImmutable $datePaid = null,
        public ?string $paymentMethod = null,
        public ?string $notes = null,
    ) {}
}
