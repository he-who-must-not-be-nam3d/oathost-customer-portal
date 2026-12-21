<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class InvoiceSearchResult
{
    /**
     * @param  array<int, Invoice>  $invoices
     */
    public function __construct(
        public array $invoices,
        public int $total,
        public bool $truncated,
    ) {}
}
