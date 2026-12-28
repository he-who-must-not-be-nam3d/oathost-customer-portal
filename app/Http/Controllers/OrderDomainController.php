<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use App\Services\Store\PortalCart;
use App\Services\Store\StoreSelectionValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class OrderDomainController extends Controller
{
    public function __construct(
        private WhmcsStoreReader $store,
        private WhmcsDashboardReader $customers,
        private StoreSelectionValidator $validator,
        private PortalCart $cart,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);
        $tlds = [];
        $currencyCode = '';
        $loadError = false;
        $domainName = strtolower(trim((string) old('domain_name', $request->query('domain_name', ''))));
        $domainType = (string) old('domain_type', $request->query('domain_type', 'register'));
        $result = null;

        try {
            $tlds = $this->store->tldPricing($clientId);
            $currencyCode = $this->currencyCode($user, $clientId);
        } catch (Throwable $exception) {
            Log::warning('Domain order catalog could not be loaded.', [
                'user_id' => $user?->getKey(),
                'exception' => $exception::class,
            ]);
            $loadError = true;
        }

        if (
            ! $loadError
            && $domainName !== ''
            && in_array($domainType, ['register', 'transfer'], true)
            && filter_var($domainName, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        ) {
            try {
                $result = $this->lookupResult($domainName, $domainType, $tlds);
            } catch (Throwable $exception) {
                Log::warning('WHMCS domain availability check failed.', [
                    'user_id' => $user?->getKey(),
                    'action' => 'DomainWhois',
                    'exception' => $exception::class,
                ]);
                $result = [
                    'can_order' => false,
                    'available' => null,
                    'message' => 'Domain availability could not be checked. Please try again.',
                    'prices' => [],
                ];
            }
        }

        return view('domains.order', [
            'domainName' => $domainName,
            'domainType' => $domainType,
            'tlds' => $tlds,
            'currencyCode' => $currencyCode,
            'nameservers' => $this->cart->nameservers($user),
            'loadError' => $loadError,
            'result' => $result,
        ]);
    }

    public function check(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'domain_name' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i',
            ],
            'domain_type' => ['required', Rule::in(['register', 'transfer'])],
        ]);
        $domainName = strtolower(trim($validated['domain_name']));
        $domainType = $validated['domain_type'];

        return redirect()->route('domain-order.show', [
            'domain_name' => $domainName,
            'domain_type' => $domainType,
        ]);
    }

    public function addToCart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'domain_name' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i',
            ],
            'domain_type' => ['required', Rule::in(['register', 'transfer'])],
            'regperiod' => ['required', 'integer', 'min:1', 'max:10'],
            'epp_code' => ['nullable', 'string', 'max:255', 'required_if:domain_type,transfer'],
        ]);
        $domainName = strtolower(trim($validated['domain_name']));
        $domainType = $validated['domain_type'];
        $period = (int) $validated['regperiod'];
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);

        try {
            $tlds = $this->store->tldPricing($clientId);
        } catch (Throwable $exception) {
            Log::warning('Domain pricing could not be loaded before adding it to the cart.', [
                'user_id' => $user?->getKey(),
                'action' => 'GetTLDPricing',
                'exception' => $exception::class,
            ]);

            return back()->withErrors(['domain_name' => 'Domain pricing could not be loaded. Please try again.'])->withInput($request->except('epp_code'));
        }

        $matchingTld = $this->validator->matchingTld($domainName, $tlds);

        if ($matchingTld === null) {
            return back()->withErrors(['domain_name' => 'This domain extension is not configured for ordering.'])->withInput($request->except('epp_code'));
        }

        $prices = $domainType === 'register' ? $matchingTld->registration : $matchingTld->transfer;

        if (! isset($prices[$period])) {
            return back()->withErrors(['regperiod' => 'That registration term is not available for this extension.'])->withInput($request->except('epp_code'));
        }

        try {
            $isAvailable = $this->store->domainAvailable($domainName);
        } catch (Throwable $exception) {
            Log::warning('Domain availability could not be checked before adding it to the cart.', [
                'user_id' => $user?->getKey(),
                'action' => 'DomainWhois',
                'exception' => $exception::class,
            ]);

            return back()->withErrors(['domain_name' => 'Domain availability could not be checked. Please try again.'])->withInput($request->except('epp_code'));
        }

        if (($domainType === 'register' && ! $isAvailable) || ($domainType === 'transfer' && $isAvailable)) {
            return back()->withErrors([
                'domain_name' => $domainType === 'register'
                    ? 'This domain is already registered. Try another name or choose transfer.'
                    : 'This domain appears to be available, so it cannot be transferred.',
            ])->withInput($request->except('epp_code'));
        }

        try {
            $nameservers = $this->validator->validateNameservers($request->all());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput($request->except('epp_code'));
        }

        $currentNameservers = $this->cart->nameservers($user);

        if ($nameservers !== [] && $currentNameservers !== [] && $nameservers !== $currentNameservers) {
            return back()->withErrors([
                'ns1' => 'One nameserver set applies to every domain in this order. Update the cart nameservers before adding this domain.',
            ])->withInput($request->except('epp_code'));
        }

        $cartLines = $this->cart->lines($user);

        if (collect($cartLines)->contains(static fn (array $line): bool => ($line['type'] ?? null) !== 'domain')) {
            return back()->withErrors([
                'domain_name' => 'Standalone domain orders must be checked out separately from hosting plans.',
            ])->withInput($request->except('epp_code'));
        }

        foreach ($cartLines as $line) {
            if (strcasecmp((string) ($line['domain_name'] ?? ''), $domainName) === 0) {
                return back()->withErrors(['domain_name' => 'This domain is already in your cart.'])->withInput($request->except('epp_code'));
            }
        }

        try {
            $this->cart->add($user, [
                'type' => 'domain',
                'domain_name' => $domainName,
                'domain_type' => $domainType,
                'regperiod' => $period,
                'epp_code' => $domainType === 'transfer' ? trim((string) ($validated['epp_code'] ?? '')) : null,
            ]);
        } catch (\DomainException $exception) {
            return back()->withErrors(['cart' => $exception->getMessage()])->withInput($request->except('epp_code'));
        }

        if ($nameservers !== []) {
            $this->cart->setNameservers($user, $nameservers);
        }

        return redirect()->route('cart.index')->with('status', $domainName.' was added to your cart.');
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

    /**
     * @param  array<int, TldPricing>  $tlds
     * @return array{can_order: bool, available: bool|null, message: string, prices: array<int, string>}
     */
    private function lookupResult(string $domainName, string $domainType, array $tlds): array
    {
        $matchingTld = $this->validator->matchingTld($domainName, $tlds);

        if ($matchingTld === null) {
            return [
                'can_order' => false,
                'available' => null,
                'message' => 'This domain extension is not configured for ordering.',
                'prices' => [],
            ];
        }

        if (($domainType === 'register' && ! $matchingTld->canRegister())
            || ($domainType === 'transfer' && ! $matchingTld->canTransfer())) {
            return [
                'can_order' => false,
                'available' => null,
                'message' => $domainType === 'register'
                    ? 'Registration pricing is not configured for this extension.'
                    : 'Transfer pricing is not configured for this extension.',
                'prices' => [],
            ];
        }

        $available = $this->store->domainAvailable($domainName);
        $prices = $domainType === 'register' ? $matchingTld->registration : $matchingTld->transfer;
        $canOrder = $domainType === 'register' ? $available : ! $available;

        return [
            'can_order' => $canOrder,
            'available' => $available,
            'message' => $domainType === 'register'
                ? ($available ? 'This domain is available to register.' : 'This domain is already registered. Try another name or choose transfer.')
                : ($available ? 'This domain is not registered, so it cannot be transferred.' : 'This domain may be transferred. You will need its authorization code.'),
            'prices' => $prices,
        ];
    }
}
