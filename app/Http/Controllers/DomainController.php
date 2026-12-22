<?php

namespace App\Http\Controllers;

use App\Integrations\DNS\DnsProviderRegistry;
use App\Integrations\WHMCS\DTOs\Domain;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Integrations\WHMCS\WhmcsUrlBuilder;
use App\Models\User;
use App\Models\WhmcsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class DomainController extends Controller
{
    private const PAGE_SIZE = 10;

    private const DETAIL_TABS = ['overview', 'nameservers', 'dns', 'security', 'contacts', 'renewal', 'advanced', 'activity'];

    public function __construct(
        private WhmcsDashboardReader $reader,
        private WhmcsStoreReader $store,
        private WhmcsUrlBuilder $urls,
        private DnsProviderRegistry $dnsProviders,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:80'],
            'registrar' => ['nullable', 'string', 'max:120'],
            'renewal' => ['nullable', Rule::in(['enabled', 'disabled', 'managed'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $requestedStatus = $validated['status'] ?? null;
        $registrar = $validated['registrar'] ?? null;
        $renewal = $validated['renewal'] ?? null;
        $perPage = (int) ($validated['per_page'] ?? self::PAGE_SIZE);
        $page = (int) ($validated['page'] ?? 1);

        try {
            $allDomains = collect($this->reader->domains($user->whmcs_customer_id, 100));
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer domains could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $allDomains = collect();
            $loadError = true;
        }

        $statuses = $allDomains->pluck('status')->filter()->unique()->sort()->values();
        $registrars = $allDomains->pluck('registrar')->filter()->unique()->sort()->values();
        $status = $requestedStatus !== null && $statuses->contains($requestedStatus) ? $requestedStatus : null;
        $today = CarbonImmutable::today();
        $summary = [
            'total' => $allDomains->count(),
            'active' => $allDomains->filter(static fn (Domain $domain): bool => $domain->isActive())->count(),
            'expiring' => $allDomains->filter(static fn (Domain $domain): bool => $domain->isActive()
                && $domain->expiryDate !== null
                && $domain->expiryDate->greaterThanOrEqualTo($today)
                && $domain->expiryDate->lessThanOrEqualTo($today->addDays(30)))->count(),
            'expired' => $allDomains->filter(static fn (Domain $domain): bool => in_array(strtolower($domain->status), ['expired', 'redemption period'], true))->count(),
        ];

        $filteredDomains = $allDomains
            ->filter(function (Domain $domain) use ($query, $status, $registrar, $renewal): bool {
                $matchesQuery = $query === ''
                    || Str::contains(Str::lower($domain->domainName), Str::lower($query))
                    || Str::contains(Str::lower($domain->registrar), Str::lower($query));
                $matchesStatus = $status === null || $domain->status === $status;
                $matchesRegistrar = $registrar === null || $domain->registrar === $registrar;
                $matchesRenewal = match ($renewal) {
                    'enabled' => $domain->autoRenew === true,
                    'disabled' => $domain->autoRenew === false,
                    'managed' => $domain->autoRenew === null,
                    default => true,
                };

                return $matchesQuery && $matchesStatus && $matchesRegistrar && $matchesRenewal;
            })
            ->values();

        $domains = new Paginator(
            items: $filteredDomains->forPage($page, $perPage)->values(),
            total: $filteredDomains->count(),
            perPage: $perPage,
            currentPage: $page,
            options: ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('domains.index', compact(
            'domains',
            'loadError',
            'summary',
            'statuses',
            'registrars',
            'query',
            'status',
            'registrar',
            'renewal',
            'perPage',
        ));
    }

    public function show(Request $request, int $domain): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $domainRecord = $this->reader->domain($user->whmcs_customer_id, $domain);
        } catch (Throwable $exception) {
            Log::warning('Customer domain details could not be loaded.', [
                'user_id' => $user->getKey(),
                'domain_id' => $domain,
                'exception' => $exception::class,
            ]);

            return response()->view('domains.unavailable', status: 503);
        }

        abort_if($domainRecord === null, 404);

        $validated = $request->validate([
            'tab' => ['nullable', Rule::in(self::DETAIL_TABS)],
        ]);
        $activeTab = $validated['tab'] ?? 'overview';

        if ($activeTab === 'dns') {
            return redirect()->route('domains.dns', $domainRecord->id);
        }

        $hostingService = null;

        try {
            $hostingService = collect($this->reader->hostingServices($user->whmcs_customer_id, 100))
                ->first(fn ($service): bool => strcasecmp((string) $service->domain, $domainRecord->domainName) === 0);
        } catch (Throwable $exception) {
            Log::notice('Domain hosting association could not be loaded.', [
                'user_id' => $user->getKey(),
                'domain_id' => $domain,
                'exception' => $exception::class,
            ]);
        }

        $activity = null;

        if ($activeTab === 'activity') {
            $activity = WhmcsEvent::query()
                ->where('client_id', $user->whmcs_customer_id)
                ->where('resource_type', 'domain')
                ->where('resource_id', (string) $domainRecord->id)
                ->whereIn('event', ['domain.renewed', 'domain.transfer_completed'])
                ->orderByDesc('occurred_at')
                ->paginate(10)
                ->withQueryString();
        }

        return view('domains.show', [
            'domain' => $domainRecord,
            'detailsUrl' => $this->urls->domainDetails($domainRecord->id),
            'dnsProviderAvailable' => $this->dnsProviders->provider() !== null,
            'hostingService' => $hostingService,
            'activeTab' => $activeTab,
            'activity' => $activity,
        ]);
    }

    public function transferOut(int $domain): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $domainRecord = $this->reader->domain($user->whmcs_customer_id, $domain);
        } catch (Throwable $exception) {
            Log::warning('Customer domain transfer details could not be loaded.', [
                'user_id' => $user->getKey(),
                'domain_id' => $domain,
                'exception' => $exception::class,
            ]);

            return response()->view('domains.unavailable', status: 503);
        }

        abort_if($domainRecord === null, 404);

        $transferEvent = WhmcsEvent::query()
            ->where('client_id', $user->whmcs_customer_id)
            ->where('resource_type', 'domain')
            ->where('resource_id', (string) $domainRecord->id)
            ->where('event', 'domain.transfer_completed')
            ->orderByDesc('occurred_at')
            ->first();

        return view('domains.transfer-out', [
            'domain' => $domainRecord,
            'detailsUrl' => $this->urls->domainDetails($domainRecord->id),
            'transferEvent' => $transferEvent,
        ]);
    }

    public function transferIn(Request $request): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        $validated = $request->validate([
            'domain' => [
                'nullable',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i',
            ],
        ]);
        $domainName = strtolower(trim((string) ($validated['domain'] ?? '')));
        $loadError = false;
        $currencyCode = '';

        try {
            $tlds = $this->store->tldPricing($user->whmcs_customer_id);
            $currencyCode = $this->reader->customerSummary($user->whmcs_customer_id)->currencyCode;
        } catch (Throwable $exception) {
            Log::warning('Domain transfer pricing could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $tlds = [];
            $loadError = true;
        }

        $matchingTld = $domainName === ''
            ? null
            : collect($tlds)
                ->filter(static fn ($tld): bool => Str::endsWith($domainName, $tld->tld))
                ->sortByDesc(static fn ($tld): int => strlen($tld->tld))
                ->first();
        $transferableTlds = collect($tlds)
            ->filter(static fn ($tld): bool => $tld->canTransfer())
            ->values();

        return view('domains.transfer-in', [
            'domainName' => $domainName,
            'matchingTld' => $matchingTld,
            'transferableTlds' => $transferableTlds,
            'loadError' => $loadError,
            'currencyCode' => $currencyCode,
        ]);
    }

    public function dns(int $domain): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $domainRecord = $this->reader->domain($user->whmcs_customer_id, $domain);
        } catch (Throwable $exception) {
            Log::warning('Customer domain DNS context could not be loaded.', [
                'user_id' => $user->getKey(),
                'domain_id' => $domain,
                'exception' => $exception::class,
            ]);

            return response()->view('domains.unavailable', status: 503);
        }

        abort_if($domainRecord === null, 404);

        return view('domains.dns', ['domain' => $domainRecord]);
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
