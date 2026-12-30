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
        private WhmcsProductGroupReader $groups,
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
            function (): array {
                $products = $this->mapper->products($this->api->callOrFail('GetProducts'));
                $groupNames = $this->groups->names();

                return array_map(
                    static fn (StoreProduct $product): StoreProduct => $product->withGroupName($groupNames[$product->groupId] ?? null),
                    $products,
                );
            },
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
    public function tldPricing(?int $clientId = null): array
    {
        if ($clientId !== null && $clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTLDPricing', 'customer ID');
        }

        return $this->tldCatalog($clientId)['pricing'];
    }

    public function tldCurrencyCode(?int $clientId = null): string
    {
        if ($clientId !== null && $clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTLDPricing', 'customer ID');
        }

        return $this->tldCatalog($clientId)['currency_code'];
    }

    public function domainAvailable(string $domain): bool
    {
        $domain = strtolower(trim($domain));

        if (! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $domain)) {
            throw WhmcsApiException::invalidResponse('DomainWhois', 'domain name');
        }

        $response = $this->api->callOrFail('DomainWhois', ['domain' => $domain]);
        $status = strtolower(trim((string) ($response['status'] ?? '')));

        if (! in_array($status, ['available', 'unavailable'], true)) {
            throw WhmcsApiException::invalidResponse('DomainWhois', 'availability status');
        }

        return $status === 'available';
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

    /**
     * @return array{currency_code: string, pricing: array<int, TldPricing>}
     */
    private function tldCatalog(?int $clientId): array
    {
        $cacheKey = $clientId === null ? 'tlds:default' : 'tlds:client:'.$clientId;

        return Cache::remember(
            $this->catalogCacheKey($cacheKey),
            max(30, (int) config('whmcs.store_cache_seconds', 300)),
            function () use ($clientId): array {
                $parameters = $clientId === null ? [] : ['clientid' => $clientId];
                $response = $this->api->callOrFail('GetTLDPricing', $parameters);

                return [
                    'currency_code' => $this->mapper->tldCurrencyCode($response),
                    'pricing' => $this->mapper->tldPricing($response),
                ];
            },
        );
    }
}
