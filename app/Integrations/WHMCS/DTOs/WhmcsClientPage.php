<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class WhmcsClientPage
{
    /** @param list<WhmcsClientRecord> $clients */
    public function __construct(
        public array $clients,
        public int $totalResults,
    ) {}
}
