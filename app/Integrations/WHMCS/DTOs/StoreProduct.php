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
        public ?string $groupName = null,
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

    public function category(): string
    {
        return $this->groupName ?: 'Other';
    }

    public function withGroupName(?string $groupName): self
    {
        return new self(
            id: $this->id,
            groupId: $this->groupId,
            type: $this->type,
            name: $this->name,
            description: $this->description,
            payType: $this->payType,
            pricing: $this->pricing,
            configOptions: $this->configOptions,
            customFields: $this->customFields,
            groupName: $groupName,
        );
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
