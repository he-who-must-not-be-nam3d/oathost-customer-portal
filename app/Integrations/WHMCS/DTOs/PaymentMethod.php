<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class PaymentMethod
{
    public function __construct(
        public string $module,
        public string $displayName,
    ) {}
}
