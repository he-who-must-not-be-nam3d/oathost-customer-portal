<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\DTOs\TldPricing;
use Illuminate\Support\Facades\Cache;

class WhmcsStoreReader
{
    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    /**
     * @return array<int, StoreProduct>
     */
    public function products(?int $productId = null, ?int $groupId = null): array
    {
        if ($productId !== null && $productId <= 0) {
            throw WhmcsApiException::invalidResponse('GetProducts', 'product ID');
        }

        if ($groupId !== null && $groupId <= 0) {
            throw WhmcsApiException::invalidResponse('GetProducts', 'product group ID');
        }

        $catalog = Cache::remember(
            $this->catalogCacheKey('products'),
            max(30, (int) config('whmcs.store_cache_seconds', 300)),
            fn (): array => $this->mapper->products($this->api->callOrFail('GetProducts')),
        );

        return array_values(array_filter(
            $catalog,
            static fn (StoreProduct $item): bool => ($productId === null || $item->id === $productId)
                && ($groupId === null || $item->groupId === $groupId),
        ));
    }

    public function product(int $productId): ?StoreProduct
    {
        foreach ($this->products($productId) as $product) {
            if ($product->id === $productId) {
                return $product;
            }
        }

        return null;
    }

    /**
     * @return array<int, TldPricing>
     */
    public function tldPricing(int $clientId): array
    {
        if ($clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTLDPricing', 'customer ID');
        }

        return Cache::remember(
            $this->catalogCacheKey('tlds:client:'.$clientId),
            max(30, (int) config('whmcs.store_cache_seconds', 300)),
            fn (): array => $this->mapper->tldPricing($this->api->callOrFail('GetTLDPricing', [
                'clientid' => $clientId,
            ])),
        );
    }

    public function forgetCatalog(): void
    {
        $versionKey = 'whmcs:store:cache-version';
        Cache::add($versionKey, 1, now()->addYears(10));
        Cache::increment($versionKey);
    }

    private function catalogCacheKey(string $resource): string
    {
        $versionKey = 'whmcs:store:cache-version';
        Cache::add($versionKey, 1, now()->addYears(10));

        return sprintf('whmcs:store:v%d:%s', (int) Cache::get($versionKey, 1), $resource);
    }
}
