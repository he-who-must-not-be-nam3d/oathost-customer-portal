<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Integrations\WHMCS\WhmcsUrlBuilder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class StoreController extends Controller
{
    public function __construct(
        private WhmcsStoreReader $store,
        private WhmcsDashboardReader $customers,
        private WhmcsUrlBuilder $urls,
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
            Log::warning('WHMCS store catalog could not be loaded.', [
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
            Log::warning('WHMCS store product details could not be loaded.', [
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
            Log::warning('WHMCS TLD pricing could not be loaded for store checkout.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $tlds = [];
            $domainPricingError = true;
        }

        return view('store.show', compact('storeProduct', 'currencyCode', 'tlds', 'domainPricingError'));
    }

    public function review(Request $request, int $product): View|RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $storeProduct = $this->store->product($product);
            $currencyCode = $this->customers->customerSummary($user->whmcs_customer_id)->currencyCode;
        } catch (Throwable $exception) {
            Log::warning('WHMCS store product could not be revalidated for order review.', [
                'user_id' => $user->getKey(),
                'product_id' => $product,
                'exception' => $exception::class,
            ]);

            return response()->view('store.unavailable', status: 503);
        }

        abort_if($storeProduct === null, 404);

        $tlds = [];

        try {
            $tlds = $this->store->tldPricing($user->whmcs_customer_id);
        } catch (Throwable $exception) {
            Log::warning('WHMCS TLD pricing could not be revalidated for order review.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);
        }

        $prices = $storeProduct->pricesFor($currencyCode);
        $validated = $request->validate([
            'billing_cycle' => ['required', 'string', Rule::in(array_keys($prices))],
            'domain_option' => ['nullable', 'string', Rule::in(['whmcs', 'register', 'transfer', 'owndomain'])],
            'sld' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i'],
            'tld' => ['nullable', 'string', 'max:253'],
        ]);

        $domainOption = $validated['domain_option'] ?? 'whmcs';
        $domainName = null;

        if (in_array($domainOption, ['register', 'transfer', 'owndomain'], true)) {
            $request->validate([
                'sld' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i'],
                'tld' => ['required', 'string', 'max:253'],
            ]);

            $tldPricing = collect($tlds)->first(fn (TldPricing $availableTld): bool => $availableTld->tld === $validated['tld']);
            abort_if($tldPricing === null, 422, 'Choose a domain extension available in WHMCS.');

            if ($domainOption === 'register') {
                abort_unless($tldPricing->canRegister(), 422, 'This extension is not available for registration.');
            }

            if ($domainOption === 'transfer') {
                abort_unless($tldPricing->canTransfer(), 422, 'This extension is not available for transfer.');
            }

            $domainName = strtolower($validated['sld']).$validated['tld'];
        }

        $selectedPrice = $prices[$validated['billing_cycle']];
        $checkoutUrl = $this->urls->productCheckout(
            productId: $storeProduct->id,
            billingCycle: $selectedPrice->billingCycle,
            domainOption: in_array($domainOption, ['register', 'transfer', 'owndomain'], true) ? $domainOption : null,
            sld: in_array($domainOption, ['register', 'transfer', 'owndomain'], true) ? strtolower($validated['sld']) : null,
            tld: in_array($domainOption, ['register', 'transfer', 'owndomain'], true) ? $validated['tld'] : null,
        );

        return view('store.review', compact(
            'storeProduct',
            'selectedPrice',
            'domainOption',
            'domainName',
            'checkoutUrl',
        ));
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
