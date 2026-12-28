<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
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

    public function index(): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $products = $this->store->products();
            $currencyCode = $this->customers->customerSummary($user->whmcs_customer_id)->currencyCode;
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Store catalog could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $products = [];
            $currencyCode = '';
            $loadError = true;
        }

        return view('store.index', compact('products', 'currencyCode', 'loadError'));
    }

    public function show(int $product): View|RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $storeProduct = $this->store->product($product);
            $currencyCode = $this->customers->customerSummary($user->whmcs_customer_id)->currencyCode;
        } catch (Throwable $exception) {
            Log::warning('Store product details could not be loaded.', [
                'user_id' => $user->getKey(),
                'product_id' => $product,
                'exception' => $exception::class,
            ]);

            return response()->view('store.unavailable', status: 503);
        }

        abort_if($storeProduct === null, 404);

        try {
            $tlds = $this->store->tldPricing($user->whmcs_customer_id);
            $domainPricingError = false;
        } catch (Throwable $exception) {
            Log::warning('Domain pricing could not be loaded for the store.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $tlds = [];
            $domainPricingError = true;
        }

        return view('store.show', compact('storeProduct', 'currencyCode', 'tlds', 'domainPricingError'));
    }

    private function provisionedUser(): User|RedirectResponse
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        return $user;
    }
}
