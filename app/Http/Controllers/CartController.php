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

    public function index(Request $request): View|Response
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);

        try {
            $products = $this->store->products();
            $tlds = $this->store->tldPricing($clientId);
            $currencyCode = $this->currencyCode($user, $clientId);
        } catch (Throwable $exception) {
            Log::warning('Cart catalog could not be loaded.', [
                'user_id' => $user?->getKey(),
                'exception' => $exception::class,
            ]);

            return response()->view('cart.unavailable', status: 503);
        }

        $productsById = collect($products)->keyBy('id');
        $items = [];

        foreach ($this->cart->lines($user) as $line) {
            if (($line['type'] ?? null) === 'domain') {
                $domainItem = $this->domainItem($line, $tlds);
                $items[] = [
                    'type' => 'domain',
                    'line' => $line,
                    'product' => null,
                    'selection' => $domainItem['selection'],
                    'price' => null,
                    'domain_price' => $domainItem['price'],
                    'error' => $domainItem['error'],
                ];

                continue;
            }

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
                'type' => 'product',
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
            'nameservers' => $this->cart->nameservers($user),
            'hasErrors' => collect($items)->contains(fn (array $item): bool => $item['error'] !== null),
        ]);
    }

    public function store(Request $request, int $product): RedirectResponse|Response
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);

        try {
            $storeProduct = $this->store->product($product);
            $tlds = $this->store->tldPricing($clientId);
            $currencyCode = $this->currencyCode($user, $clientId);
        } catch (Throwable $exception) {
            Log::warning('Store product could not be loaded for cart.', [
                'user_id' => $user?->getKey(),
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

        if (in_array($selection['domain_type'], ['register', 'transfer'], true)) {
            try {
                $isAvailable = $this->store->domainAvailable($selection['domain_name']);
            } catch (Throwable $exception) {
                Log::notice('Domain availability could not be checked before adding a product to the cart.', [
                    'user_id' => $user?->getKey(),
                    'domain_type' => $selection['domain_type'],
                    'exception' => $exception::class,
                ]);

                return back()->withErrors(['domain_name' => 'Domain availability could not be checked. Please try again.'])->withInput($request->except('epp_code'));
            }

            if (($selection['domain_type'] === 'register' && ! $isAvailable)
                || ($selection['domain_type'] === 'transfer' && $isAvailable)) {
                return back()->withErrors([
                    'domain_name' => $selection['domain_type'] === 'register'
                        ? 'This domain is already registered. Choose another domain or select transfer.'
                        : 'This domain appears to be available, so it cannot be transferred. Choose registration instead.',
                ])->withInput($request->except('epp_code'));
            }
        }

        if (collect($this->cart->lines($user))->contains(static fn (array $line): bool => ($line['type'] ?? null) === 'domain')) {
            return back()->withErrors([
                'cart' => 'Standalone domain orders must be checked out separately from hosting plans.',
            ])->withInput($request->except('epp_code'));
        }

        try {
            $this->cart->add($user, [
                'type' => 'product',
                'product_id' => $storeProduct->id,
                ...$selection,
            ]);
        } catch (DomainException $exception) {
            return back()->withErrors(['cart' => $exception->getMessage()])->withInput($request->except('epp_code'));
        }

        return redirect()->route('cart.index')->with('status', $storeProduct->name.' was added to your cart.');
    }

    public function destroy(Request $request, string $line): RedirectResponse
    {
        $user = $request->user() instanceof User ? $request->user() : null;

        if (! $this->cart->remove($user, $line)) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'That cart item was already removed.']);
        }

        return redirect()->route('cart.index')->with('status', 'The item was removed from your cart.');
    }

    public function updateNameservers(Request $request): RedirectResponse
    {
        $user = $request->user() instanceof User ? $request->user() : null;

        try {
            $nameservers = $this->validator->validateNameservers($request->all());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        $this->cart->setNameservers($user, $nameservers);

        return redirect()->route('cart.index')->with(
            'status',
            $nameservers === []
                ? 'Provider default nameservers will be used for this order.'
                : 'Custom nameservers were saved for every domain in this order.',
        );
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

    /**
     * @param  array<string, mixed>  $line
     * @param  array<int, TldPricing>  $tlds
     * @return array{selection: array<string, mixed>, price: string|null, error: string|null}
     */
    private function domainItem(array $line, array $tlds): array
    {
        $domainName = strtolower(trim((string) ($line['domain_name'] ?? '')));
        $domainType = (string) ($line['domain_type'] ?? '');
        $matchingTld = $this->validator->matchingTld($domainName, $tlds);
        $period = (int) ($line['regperiod'] ?? 0);
        $prices = $domainType === 'register' ? $matchingTld?->registration : $matchingTld?->transfer;
        $price = is_array($prices) ? ($prices[$period] ?? null) : null;
        $error = null;

        if (! filter_var($domainName, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! in_array($domainType, ['register', 'transfer'], true)
            || $matchingTld === null
            || $price === null
            || ($domainType === 'transfer' && trim((string) ($line['epp_code'] ?? '')) === '')) {
            $error = 'Review the domain, registration term, or transfer authorization code.';
        }

        return [
            'selection' => [
                'domain_name' => $domainName,
                'domain_type' => $domainType,
                'domain_option' => $domainType,
                'regperiod' => $period,
                'epp_code' => $domainType === 'transfer' ? (string) ($line['epp_code'] ?? '') : null,
                'quantity' => 1,
                'billing_cycle' => '',
                'config_options' => [],
                'custom_fields' => [],
            ],
            'price' => $price,
            'error' => $error,
        ];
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
