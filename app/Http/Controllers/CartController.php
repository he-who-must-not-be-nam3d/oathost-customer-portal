<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use App\Services\Store\PortalCart;
use App\Services\Store\StoreSelectionValidator;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CartController extends Controller
{
    public function __construct(
        private PortalCart $cart,
        private StoreSelectionValidator $validator,
        private WhmcsStoreReader $store,
        private WhmcsDashboardReader $customers,
    ) {}

    public function index(): View|RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $currencyCode = $this->customers->customerSummary($user->whmcs_customer_id)->currencyCode;
            $products = $this->store->products();
            $tlds = $this->store->tldPricing($user->whmcs_customer_id);
        } catch (Throwable $exception) {
            Log::warning('Cart catalog could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return response()->view('cart.unavailable', status: 503);
        }

        $productsById = collect($products)->keyBy('id');
        $items = [];

        foreach ($this->cart->lines($user) as $line) {
            $product = $productsById->get((int) ($line['product_id'] ?? 0));
            $error = null;
            $price = null;
            $domainPrice = null;
            $selection = null;

            if (! $product instanceof StoreProduct) {
                $error = 'This product is no longer available. Remove it and choose another plan.';
            } else {
                try {
                    $selection = $this->validator->validate($this->inputFromLine($line), $product, $currencyCode, $tlds);
                    $price = $product->pricesFor($currencyCode)[$selection['billing_cycle']] ?? null;

                    if ($selection['tld'] !== null && $selection['regperiod'] !== null) {
                        $domainPrice = $this->domainPrice($selection, $tlds);
                    }
                } catch (ValidationException $exception) {
                    $error = collect($exception->errors())->flatten()->first() ?? 'Review this item before checkout.';
                }
            }

            $items[] = [
                'line' => $line,
                'product' => $product,
                'selection' => $selection,
                'price' => $price,
                'domain_price' => $domainPrice,
                'error' => $error,
            ];
        }

        return view('cart.index', [
            'items' => $items,
            'currencyCode' => $currencyCode,
            'hasErrors' => collect($items)->contains(fn (array $item): bool => $item['error'] !== null),
        ]);
    }

    public function store(Request $request, int $product): RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $storeProduct = $this->store->product($product);
            $currencyCode = $this->customers->customerSummary($user->whmcs_customer_id)->currencyCode;
            $tlds = $this->store->tldPricing($user->whmcs_customer_id);
        } catch (Throwable $exception) {
            Log::warning('Store product could not be loaded for cart.', [
                'user_id' => $user->getKey(),
                'product_id' => $product,
                'exception' => $exception::class,
            ]);

            return response()->view('store.unavailable', status: 503);
        }

        abort_if($storeProduct === null, 404);

        try {
            $selection = $this->validator->validate($request->all(), $storeProduct, $currencyCode, $tlds);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput($request->except('epp_code'));
        }

        try {
            $this->cart->add($user, [
                'product_id' => $storeProduct->id,
                ...$selection,
            ]);
        } catch (DomainException $exception) {
            return back()->withErrors(['cart' => $exception->getMessage()])->withInput($request->except('epp_code'));
        }

        return redirect()->route('cart.index')->with('status', $storeProduct->name.' was added to your cart.');
    }

    public function destroy(string $line): RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        if (! $this->cart->remove($user, $line)) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'That cart item was already removed.']);
        }

        return redirect()->route('cart.index')->with('status', 'The item was removed from your cart.');
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function inputFromLine(array $line): array
    {
        return [
            'billing_cycle' => $line['billing_cycle'] ?? '',
            'quantity' => $line['quantity'] ?? 1,
            'domain_option' => $line['domain_option'] ?? 'none',
            'domain_name' => $line['domain_name'] ?? '',
            'epp_code' => $line['epp_code'] ?? '',
            'config_options' => $line['config_options'] ?? [],
            'custom_fields' => $line['custom_fields'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $selection
     * @param  array<int, TldPricing>  $tlds
     */
    private function domainPrice(array $selection, array $tlds): ?string
    {
        $tld = collect($tlds)->first(fn (TldPricing $candidate): bool => strcasecmp($candidate->tld, (string) $selection['tld']) === 0);

        if ($tld === null || $selection['regperiod'] === null) {
            return null;
        }

        $prices = $selection['domain_type'] === 'register' ? $tld->registration : $tld->transfer;

        return $prices[(int) $selection['regperiod']] ?? null;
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
