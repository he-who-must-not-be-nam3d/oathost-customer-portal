<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class WhmcsOrder
{
    public function __construct(
        public int $id,
        public int $clientId,
        public string $status,
        public ?int $invoiceId,
        public ?CarbonImmutable $date,
    ) {}
}
