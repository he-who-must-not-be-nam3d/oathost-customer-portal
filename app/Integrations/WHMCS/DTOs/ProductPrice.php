<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class ProductPrice
{
    public function __construct(
        public string $billingCycle,
        public string $cycleLabel,
        public string $amount,
        public string $setupFee,
        public string $currencyCode,
        public string $prefix,
        public string $suffix,
    ) {}

    public function formattedAmount(): string
    {
        if ($this->billingCycle === 'free' || (float) $this->amount === 0.0) {
            return 'Free';
        }

        return $this->formatted($this->amount);
    }

    public function formattedSetupFee(): string
    {
        if ((float) $this->setupFee === 0.0) {
            return '';
        }

        return $this->formatted($this->setupFee);
    }

    private function formatted(string $amount): string
    {
        return $this->prefix.$amount.($this->suffix !== '' ? ' '.$this->suffix : '');
    }
}
