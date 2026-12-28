<?php

namespace App\Services\Store;

use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class DomainAvailabilityService
{
    private const SESSION_KEY = 'portal.domain.availability.checks';

    private const CHECK_TTL_SECONDS = 180;

    private const MAX_CACHED_CHECKS = 10;

    public function __construct(
        private WhmcsStoreReader $store,
        private StoreSelectionValidator $validator,
    ) {}

    /**
     * @return array{
     *     ok: bool,
     *     domain: string,
     *     supported: bool,
     *     available: bool|null,
     *     can_use_existing: bool,
     *     can_register: bool,
     *     can_transfer: bool,
     *     register_price: string|null,
     *     transfer_price: string|null,
     *     currency_code: string,
     *     message: string
     * }
     *
     * @throws ValidationException
     */
    public function check(string $domain, ?User $user): array
    {
        $domain = strtolower(trim($domain));

        if (! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $domain) !== 1) {
            throw ValidationException::withMessages(['domain_name' => 'Enter a valid domain name.']);
        }

        $clientId = $this->clientId($user);
        $available = $this->store->domainAvailable($domain);

        try {
            $tlds = $this->store->tldPricing($clientId);
            $currencyCode = $this->store->tldCurrencyCode($clientId);
        } catch (Throwable $exception) {
            Log::notice('TLD pricing could not be loaded during domain availability lookup.', [
                'domain_tld' => substr(strrchr($domain, '.') ?: '', 1),
                'exception' => $exception::class,
            ]);
            $tlds = [];
            $currencyCode = '';
        }

        $tld = $this->validator->matchingTld($domain, $tlds);

        if (! $tld instanceof TldPricing) {
            return $this->remember($domain, $clientId, [
                'ok' => true,
                'domain' => $domain,
                'supported' => false,
                'available' => $available,
                'can_use_existing' => ! $available,
                'can_register' => false,
                'can_transfer' => false,
                'register_price' => null,
                'transfer_price' => null,
                'currency_code' => $currencyCode,
                'message' => $available
                    ? 'This extension is not configured for registration or transfer. It can still be used if it is already registered.'
                    : 'This domain is already registered and can be used with hosting.',
            ]);
        }

        $registerPrice = $tld->registration[1] ?? null;
        $transferPrice = $tld->transfer[1] ?? null;

        return $this->remember($domain, $clientId, [
            'ok' => true,
            'domain' => $domain,
            'supported' => true,
            'available' => $available,
            'can_use_existing' => ! $available,
            'can_register' => $registerPrice !== null,
            'can_transfer' => $transferPrice !== null,
            'register_price' => $registerPrice,
            'transfer_price' => $transferPrice,
            'currency_code' => $currencyCode,
            'message' => $available ? 'Domain is available.' : 'Domain is already registered.',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recent(string $domain, ?User $user): ?array
    {
        $domain = strtolower(trim($domain));
        $clientId = $this->clientId($user);
        $checks = session(self::SESSION_KEY, []);

        if (! is_array($checks)) {
            return null;
        }

        $check = $checks[$this->cacheKey($domain, $clientId)] ?? null;

        if (! is_array($check)
            || ($check['domain'] ?? null) !== $domain
            || ($check['client_id'] ?? null) !== $clientId
            || ! is_int($check['expires_at'] ?? null)
            || $check['expires_at'] < now()->timestamp) {
            return null;
        }

        return $check;
    }

    public function confirms(string $domain, ?User $user, string $domainType): bool
    {
        $check = $this->recent($domain, $user);

        if ($check === null) {
            return false;
        }

        return match ($domainType) {
            'owndomain' => ($check['can_use_existing'] ?? false) === true,
            'register' => ($check['supported'] ?? false) && ($check['available'] ?? false) === true && ($check['can_register'] ?? false) === true,
            'transfer' => ($check['supported'] ?? false) && ($check['available'] ?? true) === false && ($check['can_transfer'] ?? false) === true,
            default => false,
        };
    }

    private function clientId(?User $user): ?int
    {
        if ($user === null || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return null;
        }

        return $user->whmcs_customer_id;
    }

    /**
     * @param  array<string, bool|int|string|null>  $result
     * @return array{
     *     ok: bool,
     *     domain: string,
     *     supported: bool,
     *     available: bool|null,
     *     can_use_existing: bool,
     *     can_register: bool,
     *     can_transfer: bool,
     *     register_price: string|null,
     *     transfer_price: string|null,
     *     currency_code: string,
     *     message: string
     * }
     */
    private function remember(string $domain, ?int $clientId, array $result): array
    {
        $checks = session(self::SESSION_KEY, []);
        $checks = is_array($checks) ? $checks : [];
        $now = now()->timestamp;
        $checks = array_filter(
            $checks,
            static fn (mixed $check): bool => is_array($check)
                && is_int($check['expires_at'] ?? null)
                && $check['expires_at'] >= $now,
        );

        $checks[$this->cacheKey($domain, $clientId)] = [
            ...$result,
            'client_id' => $clientId,
            'expires_at' => $now + self::CHECK_TTL_SECONDS,
        ];

        session()->put(self::SESSION_KEY, array_slice($checks, -self::MAX_CACHED_CHECKS, null, true));

        return $result;
    }

    private function cacheKey(string $domain, ?int $clientId): string
    {
        return hash('sha256', $domain.'|'.($clientId ?? 'guest'));
    }
}
