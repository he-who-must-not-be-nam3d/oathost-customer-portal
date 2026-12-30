<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class StoreController extends Controller
{
    public function __construct(
        private WhmcsStoreReader $store,
        private WhmcsDashboardReader $customers,
    ) {}

    public function index(Request $request): View|Response
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);

        try {
            $products = $this->store->products();
            $currencyCode = $this->currencyCode($user, $clientId);
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Store catalog could not be loaded.', [
                'user_id' => $user?->getKey(),
                'exception' => $exception::class,
            ]);

            $products = [];
            $currencyCode = '';
            $loadError = true;
        }

        $categories = collect($products)
            ->map(fn (StoreProduct $product): string => $product->category())
            ->unique()
            ->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->values()
            ->all();

        $requestedCategory = $request->query('category');
        $selectedCategory = is_string($requestedCategory) && in_array($requestedCategory, $categories, true)
            ? $requestedCategory
            : null;

        if ($selectedCategory !== null) {
            $products = array_values(array_filter(
                $products,
                fn (StoreProduct $product): bool => $product->category() === $selectedCategory,
            ));
        }

        return view('store.index', compact('products', 'categories', 'selectedCategory', 'currencyCode', 'loadError'));
    }

    public function show(Request $request, int $product): View|Response
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);

        try {
            $storeProduct = $this->store->product($product);
            $currencyCode = $this->currencyCode($user, $clientId);
        } catch (Throwable $exception) {
            Log::warning('Store product details could not be loaded.', [
                'user_id' => $user?->getKey(),
                'product_id' => $product,
                'exception' => $exception::class,
            ]);

            return response()->view('store.unavailable', status: 503);
        }

        abort_if($storeProduct === null, 404);

        try {
            $tlds = $this->store->tldPricing($clientId);
            $domainPricingError = false;
        } catch (Throwable $exception) {
            Log::warning('Domain pricing could not be loaded for the store.', [
                'user_id' => $user?->getKey(),
                'exception' => $exception::class,
            ]);

            $tlds = [];
            $domainPricingError = true;
        }

        return view('store.show', compact('storeProduct', 'currencyCode', 'tlds', 'domainPricingError'));
    }

    private function clientId(?User $user): ?int
    {
        if ($user === null || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return null;
        }

        return $user->whmcs_customer_id;
    }

    private function currencyCode(?User $user, ?int $clientId): string
    {
        if ($clientId !== null) {
            return $this->customers->customerSummary($clientId)->currencyCode;
        }

        return $this->store->tldCurrencyCode();
    }
}
