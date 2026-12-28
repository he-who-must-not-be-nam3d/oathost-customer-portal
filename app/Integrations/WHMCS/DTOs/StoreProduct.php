<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class StoreProduct
{
    /**
     * @param  array<string, array<string, ProductPrice>>  $pricing
     * @param  array<int, array{id: int, name: string, type: string, required: bool, choices: array<int, array{id: int, name: string}>}>  $configOptions
     * @param  array<int, array{id: int, name: string, description: string, required: bool}>  $customFields
     */
    public function __construct(
        public int $id,
        public int $groupId,
        public string $type,
        public string $name,
        public string $description,
        public string $payType,
        public array $pricing,
        public array $configOptions,
        public array $customFields,
    ) {}

    /**
     * @return array<string, ProductPrice>
     */
    public function pricesFor(string $currencyCode): array
    {
        foreach ($this->pricing as $currency => $prices) {
            if (strcasecmp($currency, $currencyCode) === 0) {
                return $prices;
            }
        }

        return $this->pricing['*'] ?? [];
    }

    public function isSharedHosting(): bool
    {
        return strtolower($this->type) === 'hostingaccount';
    }

    /**
     * @return array<string, ProductPrice>
     */
    public function purchasePricesFor(string $currencyCode): array
    {
        $prices = $this->pricesFor($currencyCode);

        if (! $this->isSharedHosting()) {
            return $prices;
        }

        return isset($prices['annually']) ? ['annually' => $prices['annually']] : [];
    }
}
