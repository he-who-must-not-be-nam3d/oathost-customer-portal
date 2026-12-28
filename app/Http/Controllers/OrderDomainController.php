<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use App\Services\Store\DomainAvailabilityService;
use App\Services\Store\PortalCart;
use App\Services\Store\StoreSelectionValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class OrderDomainController extends Controller
{
    public function __construct(
        private WhmcsStoreReader $store,
        private WhmcsDashboardReader $customers,
        private DomainAvailabilityService $availability,
        private StoreSelectionValidator $validator,
        private PortalCart $cart,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);
        $tlds = [];
        $currencyCode = '';
        $loadError = false;
        $domainName = strtolower(trim((string) old('domain_name', $request->query('domain_name', ''))));
        $domainType = (string) old('domain_type', $request->query('domain_type', 'register'));
        $result = null;
        $transferPrice = null;

        if (! in_array($domainType, ['register', 'transfer'], true)) {
            $domainType = 'register';
        }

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
            && $domainType === 'register'
            && filter_var($domainName, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        ) {
            try {
                $result = $this->registrationHandoffResult(
                    $domainName,
                    $this->availability->recent($domainName, $user),
                    $tlds,
                );

                if ($domainType === 'register' && $result['can_order']) {
                    try {
                        $this->addStandaloneDomain($user, $domainName, 'register', null);
                    } catch (\DomainException $exception) {
                        return redirect()->route('cart.index')->withErrors(['cart' => $exception->getMessage()]);
                    }

                    return redirect()->route('cart.index')->with('status', $domainName.' was added to your cart for 1 year.');
                }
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

        if (! $loadError && $domainType === 'transfer' && $domainName !== '') {
            $matchingTld = $this->validator->matchingTld($domainName, $tlds);
            $transferPrice = $matchingTld?->transfer[1] ?? null;
        }

        return view('domains.order', [
            'domainName' => $domainName,
            'domainType' => $domainType,
            'tlds' => $tlds,
            'currencyCode' => $currencyCode,
            'nameservers' => $this->cart->nameservers($user),
            'transferPrice' => $transferPrice,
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
            'domain_type' => ['nullable', Rule::in(['register'])],
        ]);
        $domainName = strtolower(trim($validated['domain_name']));
        $user = $request->user() instanceof User ? $request->user() : null;

        try {
            $this->availability->check($domainName, $user);
        } catch (Throwable $exception) {
            Log::warning('Domain availability could not be checked from the portal order form.', [
                'user_id' => $user?->getKey(),
                'action' => 'DomainWhois',
                'exception' => $exception::class,
            ]);

            return back()->withErrors(['domain_name' => 'Domain availability could not be checked. Please try again.'])->withInput();
        }

        return redirect()->route('domain-order.show', [
            'domain_name' => $domainName,
            'domain_type' => 'register',
        ]);
    }

    public function checkAvailability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain_name' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i',
            ],
        ]);
        $user = $request->user() instanceof User ? $request->user() : null;

        try {
            return response()
                ->json($this->availability->check($validated['domain_name'], $user))
                ->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            Log::warning('Domain availability check failed.', [
                'user_id' => $user?->getKey(),
                'action' => 'DomainWhois',
                'exception' => $exception::class,
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Domain availability could not be checked. Please try again.',
            ], 502)->header('Cache-Control', 'no-store');
        }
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
            'epp_code' => ['required', 'string', 'max:255'],
        ]);
        $domainName = strtolower(trim($validated['domain_name']));
        $user = $request->user() instanceof User ? $request->user() : null;
        $clientId = $this->clientId($user);

        try {
            $tlds = $this->store->tldPricing($clientId);
        } catch (Throwable $exception) {
            Log::warning('Domain transfer pricing could not be loaded before adding it to the cart.', [
                'user_id' => $user?->getKey(),
                'action' => 'GetTLDPricing',
                'exception' => $exception::class,
            ]);

            return back()->withErrors(['domain_name' => 'Transfer pricing could not be loaded. Please try again.'])->withInput($request->except('epp_code'));
        }

        $matchingTld = $this->validator->matchingTld($domainName, $tlds);

        if ($matchingTld === null) {
            return back()->withErrors(['domain_name' => 'This domain extension is not configured for ordering.'])->withInput($request->except('epp_code'));
        }

        if (! $matchingTld->canTransfer() || ! isset($matchingTld->transfer[1])) {
            return back()->withErrors(['domain_name' => 'A one-year transfer price is not configured for this extension.'])->withInput($request->except('epp_code'));
        }

        if (! $this->availability->confirms($domainName, $user, 'transfer')) {
            return back()->withErrors([
                'domain_name' => 'Check that this domain is registered and transferable, then try again.',
            ])->withInput($request->except('epp_code'));
        }

        try {
            $this->addStandaloneDomain($user, $domainName, 'transfer', trim($validated['epp_code']));
        } catch (\DomainException $exception) {
            return back()->withErrors(['cart' => $exception->getMessage()])->withInput($request->except('epp_code'));
        }

        return redirect()->route('cart.index')->with('status', $domainName.' was added to your cart as a one-year transfer.');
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
     * @param  array<string, mixed>|null  $availabilityCheck
     * @param  array<int, TldPricing>  $tlds
     * @return array{can_order: bool, available: bool|null, message: string, transfer_available: bool}
     */
    private function registrationHandoffResult(string $domainName, ?array $availabilityCheck, array $tlds): array
    {
        $matchingTld = $this->validator->matchingTld($domainName, $tlds);

        if ($matchingTld === null) {
            return [
                'can_order' => false,
                'available' => null,
                'message' => 'This domain extension is not configured for ordering.',
                'transfer_available' => false,
            ];
        }

        if (! $matchingTld->canRegister() || ! isset($matchingTld->registration[1])) {
            return [
                'can_order' => false,
                'available' => null,
                'message' => 'One-year registration pricing is not configured for this extension.',
                'transfer_available' => $matchingTld->canTransfer() && isset($matchingTld->transfer[1]),
            ];
        }

        $transferAvailable = $matchingTld->canTransfer() && isset($matchingTld->transfer[1]);

        if ($availabilityCheck === null) {
            return [
                'can_order' => true,
                'available' => true,
                'message' => 'This domain was checked by the storefront and added to your cart for one year.',
                'transfer_available' => $transferAvailable,
            ];
        }

        $available = $availabilityCheck['available'] ?? null;
        $canRegister = ($availabilityCheck['can_register'] ?? false) === true;

        if (! $availabilityCheck['supported'] || ! is_bool($available)) {
            return [
                'can_order' => false,
                'available' => is_bool($available) ? $available : null,
                'message' => (string) ($availabilityCheck['message'] ?? 'Domain availability could not be confirmed.'),
                'transfer_available' => ($availabilityCheck['can_transfer'] ?? false) === true && $transferAvailable,
            ];
        }

        $canOrder = $available && $canRegister;

        return [
            'can_order' => $canOrder,
            'available' => $available,
            'message' => $canOrder
                ? 'This domain is available to register for one year.'
                : ($available ? 'One-year registration is not available for this extension.' : 'This domain is already registered. Try another name or initiate a transfer.'),
            'transfer_available' => ($availabilityCheck['can_transfer'] ?? false) === true && $transferAvailable,
        ];
    }

    private function addStandaloneDomain(?User $user, string $domainName, string $domainType, ?string $eppCode): void
    {
        foreach ($this->cart->lines($user) as $line) {
            if (($line['type'] ?? null) !== 'domain') {
                throw new \DomainException('Standalone domain orders must be checked out separately from hosting plans.');
            }

            if (strcasecmp((string) ($line['domain_name'] ?? ''), $domainName) === 0) {
                throw new \DomainException('This domain is already in your cart.');
            }
        }

        $this->cart->add($user, [
            'type' => 'domain',
            'domain_name' => $domainName,
            'domain_type' => $domainType,
            'regperiod' => 1,
            'epp_code' => $domainType === 'transfer' ? $eppCode : null,
        ]);
    }
}
