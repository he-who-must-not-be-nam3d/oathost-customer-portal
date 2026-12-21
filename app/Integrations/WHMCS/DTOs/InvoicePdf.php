<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class InvoicePdf
{
    public function __construct(
        public string $filename,
        public string $content,
    ) {}
}
