<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\PaymentMethod;
use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsOrderCreator;
use App\Integrations\WHMCS\WhmcsPaymentReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use App\Services\Store\PortalCart;
use App\Services\Store\StoreSelectionValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CheckoutController extends Controller
{
    public function __construct(
        private PortalCart $cart,
        private StoreSelectionValidator $validator,
        private WhmcsStoreReader $store,
        private WhmcsDashboardReader $customers,
        private WhmcsPaymentReader $payments,
        private WhmcsOrderCreator $orders,
    ) {}

    public function show(): View|RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        if ($this->cart->count($user) === 0) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Your cart is empty.']);
        }

        try {
            [$currencyCode, $tlds, $products, $methods] = $this->loadContext($user);
        } catch (Throwable $exception) {
            Log::warning('Checkout context could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return response()->view('checkout.unavailable', status: 503);
        }

        [$items, $hasErrors] = $this->validatedItems($user, $products, $currencyCode, $tlds);

        return view('checkout.show', [
            'items' => $items,
            'currencyCode' => $currencyCode,
            'methods' => $methods,
            'hasErrors' => $hasErrors,
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        if ($this->cart->count($user) === 0) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Your cart is empty.']);
        }

        try {
            [$currencyCode, $tlds, $products, $methods] = $this->loadContext($user);
        } catch (Throwable $exception) {
            Log::warning('Checkout context could not be loaded for order placement.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return response()->view('checkout.unavailable', status: 503);
        }

        if ($methods === []) {
            return back()->withErrors(['checkout' => 'No payment method is currently available for your account. Contact support before ordering.']);
        }

        [$items, $hasErrors] = $this->validatedItems($user, $products, $currencyCode, $tlds);

        if ($hasErrors || $items === []) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Review the highlighted cart items before placing your order.']);
        }

        $lines = [];

        foreach ($items as $item) {
            $lines[] = ['product_id' => $item['product']->id, ...$item['selection']];
        }

        try {
            $created = $this->orders->create(
                clientId: $user->whmcs_customer_id,
                paymentMethod: $methods[0]->module,
                lines: $lines,
            );
        } catch (Throwable $exception) {
            Log::warning('Store order could not be created.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return back()->withErrors(['checkout' => 'Your order could not be placed. Please try again or contact support.']);
        }

        $this->cart->clear($user);

        if ($created->invoiceId !== null) {
            return redirect()
                ->route('billing.invoices.pay', $created->invoiceId)
                ->with('status', 'Your order has been placed. Review and pay the invoice below.');
        }

        return redirect()
            ->route('billing.invoices.index')
            ->with('status', 'Your order has been placed. Any invoice will appear in billing shortly.');
    }

    /**
     * @return array{0: string, 1: array<int, TldPricing>, 2: array<int, StoreProduct>, 3: array<int, PaymentMethod>}
     */
    private function loadContext(User $user): array
    {
        return [
            $this->customers->customerSummary($user->whmcs_customer_id)->currencyCode,
            $this->store->tldPricing($user->whmcs_customer_id),
            $this->store->products(),
            $this->payments->methods(),
        ];
    }

    /**
     * @param  array<int, StoreProduct>  $products
     * @param  array<int, TldPricing>  $tlds
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private function validatedItems(User $user, array $products, string $currencyCode, array $tlds): array
    {
        $productsById = collect($products)->keyBy('id');
        $items = [];
        $hasErrors = false;

        foreach ($this->cart->lines($user) as $line) {
            $product = $productsById->get((int) ($line['product_id'] ?? 0));
            $error = null;
            $selection = null;
            $price = null;
            $domainPrice = null;

            if (! $product instanceof StoreProduct) {
                $error = 'This product is no longer available. Remove it from your cart.';
                $hasErrors = true;
            } else {
                try {
                    $selection = $this->validator->validate([
                        'billing_cycle' => $line['billing_cycle'] ?? '',
                        'quantity' => $line['quantity'] ?? 1,
                        'domain_option' => $line['domain_option'] ?? 'none',
                        'domain_name' => $line['domain_name'] ?? '',
                        'epp_code' => $line['epp_code'] ?? '',
                        'config_options' => $line['config_options'] ?? [],
                        'custom_fields' => $line['custom_fields'] ?? [],
                    ], $product, $currencyCode, $tlds);
                    $price = $product->pricesFor($currencyCode)[$selection['billing_cycle']] ?? null;

                    if ($selection['tld'] !== null && $selection['regperiod'] !== null) {
                        $matchingTld = collect($tlds)->first(fn (TldPricing $candidate): bool => strcasecmp($candidate->tld, (string) $selection['tld']) === 0);
                        $domainPrice = $selection['domain_type'] === 'register'
                            ? ($matchingTld?->registration[(int) $selection['regperiod']] ?? null)
                            : ($matchingTld?->transfer[(int) $selection['regperiod']] ?? null);
                    }
                } catch (ValidationException $exception) {
                    $error = collect($exception->errors())->flatten()->first() ?? 'Review this item before checkout.';
                    $hasErrors = true;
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

        return [$items, $hasErrors];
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
