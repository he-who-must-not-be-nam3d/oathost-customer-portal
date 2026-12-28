# 6. Hosting services

## What this area does

Lists the authenticated customer's WHMCS products/services and shows a detail view. It is read-only; upgrades, cancellations and other changes are requested through prefilled portal support tickets rather than WHMCS client-area links. The portal never stores a copy of hosting services.

## Routes and controllers

| Route | Name | Handler |
|---|---|---|
| `GET /services` | `hosting.index` | `HostingServiceController@index` |
| `GET /services/{service}` | `hosting.show` | `HostingServiceController@show` |

Both use the auth/verified/setup group. Each method calls `provisionedUser()`: if the user is not provisioned or lacks a positive `whmcs_customer_id`, redirect to `dashboard` (the middleware normally prevents this state).

## Data flow

1. Controller calls `WhmcsDashboardReader::hostingServices($user->whmcs_customer_id, 100)` or `hostingService($clientId, $serviceId)`.
2. The reader calls WHMCS API `GetClientsProducts` through `WhmcsApiContract::callOrFail`, limits the page size, checks the response client ID when present, and maps rows to `App\Integrations\WHMCS\DTOs\HostingService` via `WhmcsResponseMapper`.
3. `hostingService` filters the mapped rows for the requested ID and returns null when the service is not owned/not found.
4. Index catches `Throwable`, logs `user_id` + exception class only, and renders `hosting.index` with an empty list and `loadError = true`. Detail catches failures and renders `hosting.unavailable` with HTTP 503. A null owned service becomes 404.
5. Detail builds portal support-ticket links with prefilled subject/message context for plan changes/upgrades and cancellation requests (`support.tickets.create`). No WHMCS client-area URLs are rendered or derived in the view.

## Ownership and security

- Ownership is enforced by querying WHMCS with the authenticated user's `whmcs_customer_id`; the URL `{service}` is numeric and never accepted as a client identifier.
- Both methods require numeric route parameters (`whereNumber`).
- Never expose raw API errors, tokens, WHMCS URLs, credentials, or arbitrary service fields. Add display fields to the DTO/mapper intentionally.
- If WHMCS returns an inconsistent client ID, the reader throws an invalid-response exception and the page enters the failure state.

## How to edit an existing field

1. Adjust the `HostingService` DTO (typed, readonly properties) and `WhmcsResponseMapper::hostingServices` to map the WHMCS response field.
2. Update `resources/views/hosting/index.blade.php` and/or `show.blade.php` using existing UI components and theme tokens.
3. Avoid exposing sensitive server credentials (panel passwords, IPs only if intended). Product fields are already customer-facing WHMCS data; still verify each newly exposed field is appropriate.
4. Update mapper/feature tests with representative WHMCS payloads.

## How to add a related feature

- **New read-only overview (usage, addons, renewals):** add a typed method to `WhmcsDashboardReader` or a focused reader using an approved WHMCS API call; reuse the client-ID ownership guard and DTO mapping. Add a controller/Livewire component inside the `auth,verified,EnsureAccountSetup` group and a feature test for success/failure/not-found.
- **Service action/upgrade/cancel:** use prefilled support-ticket requests (service ID/name in subject/context) so support handles WHMCS product changes without exposing WHMCS. Do not implement billing mutations directly in the portal unless the roadmap explicitly adds an approved WHMCS API workflow; even then mutations belong in a service with idempotency and audit tests.
- **Filtering or pagination:** WHMCS `GetClientsProducts` returns up to the requested limit. The portal currently requests 100 and does not paginate. If adding filters, do not silently drop beyond the fetched set; either request bounded pages from WHMCS or document the limit and show it in UI.
- **Caching:** no service caching exists today. If adding it, key by client ID, invalidate on relevant webhook/event or short TTL, and never share across customers.

## Tests

See hosting feature tests and `tests/Feature/Integrations/` reader/mapper tests. Cover empty list, populated list/detail, WHMCS error (503/loadError), missing or foreign service (404), unprovisioned redirect, and absence of WHMCS wording/links with working support-ticket links.
