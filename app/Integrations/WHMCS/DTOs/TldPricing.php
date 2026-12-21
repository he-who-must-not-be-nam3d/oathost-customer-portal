<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class TldPricing
{
    /**
     * @param  array<int, string>  $registration
     * @param  array<int, string>  $transfer
     */
    public function __construct(
        public string $tld,
        public array $registration,
        public array $transfer,
    ) {}

    public function canRegister(): bool
    {
        return $this->registration !== [];
    }

    public function canTransfer(): bool
    {
        return $this->transfer !== [];
    }
}
