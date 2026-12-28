# 7. Domains, DNS and transfers

## What this area does

Lists customer domains with search/filter/pagination, shows domain summary and activity, exposes a DNS manager when a real DNS adapter is configured, supports portal nameserver and auto-renewal updates, and provides transfer-in/transfer-out guidance. Domain registration/transfer purchases are submitted through the portal cart and WHMCS `AddOrder`; registrar-specific actions (lock, contacts, EPP, glue, forwarding) are requested through support-ticket guidance.

## Routes

| Route | Name | Handler |
|---|---|---|
| `GET /domains` | `domains.index` | `DomainController@index` |
| `GET /domains/{domain}` | `domains.show` | `DomainController@show` |
| `GET /domains/{domain}/dns` | `domains.dns` | `DomainController@dns` |
| `GET /domains/transfer-in` | `domains.transfer-in` | `DomainController@transferIn` |
| `GET /domains/{domain}/transfer-out` | `domains.transfer-out` | `DomainController@transferOut` |
| `POST /domains/{domain}/nameservers` | `domains.nameservers.update` | `DomainController@updateNameservers` (throttle 10/min) |
| `POST /domains/{domain}/renewal` | `domains.renewal.update` | `DomainController@updateRenewal` (throttle 10/min) |

All are in the provisioned portal middleware group and numeric IDs are constrained with `whereNumber`.

## Listing

`index` validates `q`, `status`, `registrar`, `renewal` (`enabled|disabled|managed`), `per_page` (10/25/50), and `page`. It fetches up to 100 domains from `WhmcsDashboardReader::domains($clientId, 100)` and filters in memory.

- Summary: total, active, expiring within 30 days (active with non-past expiry), expired (`expired` or `redemption period`).
- Filter values are derived from the fetched collection; unknown status/registrar/renewal values are ignored or validated.
- Pagination uses `LengthAwarePaginator` preserving the query string. Because WHMCS is asked for at most 100, larger portfolios are not fully represented—document this limitation or add bounded paging if needed.
- On WHMCS failure it logs safe context, renders empty data with `loadError = true`.

## Detail and activity

`show` verifies ownership by calling `WhmcsDashboardReader::domain($clientId, $domain)`. Failure → `domains.unavailable` 503; null → 404. Tabs are allowlisted: `overview`, `nameservers`, `dns`, `security`, `contacts`, `renewal`, `advanced`, `activity`. Requesting `tab=dns` redirects to the dedicated DNS page.

For non-DNS tabs the controller tries to associate a hosting service by case-insensitive matching of service domain to domain name; failures are non-fatal. For the `activity` tab it reads portal `whmcs_events` rows where `client_id` matches the customer, `resource_type = 'domain'`, `resource_id` is the domain ID, and event is `domain.renewed` or `domain.transfer_completed`, newest first, paginated 10. This is portal event history, not a WHMCS audit log. It shows only events delivered to the portal.

No WHMCS URLs are rendered. Nameservers are updated with a portal form (`ns1`/`ns2` required, `ns3`–`ns5` sequential optional hostnames) that rechecks ownership and calls `WhmcsDashboardReader::updateNameservers()` (`DomainUpdateNameservers`). Auto-renewal is toggled with a validated boolean form that calls `updateAutoRenew()` (`UpdateClientDomain` with `donotrenew = !autoRenew`). Both redirect back to the relevant tab with a status or generic error. Security/privacy/contacts/advanced tabs render support-ticket CTAs with safe prefilled context; EPP/auth codes are never stored or displayed.

## Transfer in and out

- `transferIn` optionally validates a domain regex, loads TLD pricing from `WhmcsStoreReader::tldPricing($clientId)` and the customer currency. It finds the longest matching TLD and lists transferable TLDs. Missing pricing shows `loadError`; transfer-in guidance points to the portal store/checkout flow. Do not claim a domain is transferable solely from local data; WHMCS validates availability.
- `transferOut` verifies domain ownership and looks up the latest `domain.transfer_completed` event for the customer/domain. It shows transfer instructions, support-ticket links for authorization/lock help and any recorded transfer event. EPP/auth codes are never shown by the portal; WHMCS/registrar validates release.

## DNS management (Livewire)

`GET /domains/{domain}/dns` verifies the domain with WHMCS and renders the `App\Livewire\Domains\ManageDnsRecords` component (`resources/views/livewire/domains/manage-dns-records.blade.php`). `Domains.dnsProviderAvailable` reflects whether `DnsProviderRegistry::provider()` resolves a valid adapter.

Key rules in `ManageDnsRecords`:

- `domainId` and `domainName` are `#[Locked]`. On every public action (`saveRecord`, `editRecord`, `deleteRecord`, etc.) the component re-fetches the domain with the authenticated user's WHMCS client ID. `Auth` must be provisioned; otherwise 404/503.
- If no provider implements `App\Integrations\DNS\DnsProvider`, DNS controls are unavailable, `providerAvailable` is false and no record listing is attempted.
- Record types allowed: `A`, `AAAA`, `CNAME`, `MX`, `TXT`, `SRV`, `CAA`. Name is limited to DNS-safe characters, TTL 60–604800, priority 0–65535 and required for MX/SRV. A/AAAA content is validated as IPv4/IPv6; other content is bounded to 4096 chars.
- `DnsRecordInput` is the write DTO; `DnsRecord` is the read DTO. Before edit/delete, `findOwnedRecord` confirms the record ID exists in the zone returned by the adapter for that owned domain. Record IDs are compared with `hash_equals`.
- Delete is two-step (`confirmDelete` sets pending ID, `deletePendingRecord` acts). Provider exceptions are logged with domain ID + exception class and surfaced as a generic message.
- The provider contract is `records(zone)`, `createRecord(zone, DnsRecordInput)`, `updateRecord(zone, recordId, DnsRecordInput)`, `deleteRecord(zone, recordId)`.

### Adding a DNS provider

1. Implement `DnsProvider` in `app/Integrations/DNS`, mapping provider fields to the DTOs and validating provider responses.
2. Bind/configure via `DNS_PROVIDER=<FQCN>` (`config/dns.php`) and credentials in `.env`. `DnsProviderRegistry` instantiates it through the container and returns null if invalid or failing.
3. Zone ownership is established by the WHMCS domain name. The adapter must never accept an arbitrary zone from user input and must scope credentials/API calls to that zone.
4. Add contract/adapter tests with HTTP fakes covering read/create/update/delete, provider errors and mismatched zones. Add feature tests for Livewire actions with a fake provider bound in the container.
5. Update `docs/INTEGRATIONS.md` and deployment env docs. Until a provider is configured, leave DNS unavailable rather than adding fake data.

## How to add or change domain features

- Add display fields in `App\Integrations\WHMCS\DTOs\Domain` + mapper + views + mapper tests.
- Add event-driven history by processing the corresponding event in `WhmcsEventCatalog`/handlers and updating the `whmcs_events` query; keep event retention in mind (processed events are pruned after `WHMCS_HOOK_EVENT_RETENTION_DAYS`).
- Add new domain actions through a typed WHMCS reader method with ownership checks, validation, throttling and tests; never fabricate WHMCS URLs or expose EPP codes in Blade.

## Tests

See domain feature tests, `tests/Feature/Integrations/` domain mapper/reader/store tests, DNS adapter/Livewire tests, and webhook/event tests for domain renewal. Cover filters and pagination, ownership 404/503, missing pricing, transfer guidance, DNS without provider, record validation, unauthorized domain IDs and provider failures.
