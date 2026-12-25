# Integrations

## WHMCS

WHMCS communication lives in `app/Integrations/WHMCS` and uses the legacy External API (`includes/api.php`). `WhmcsApiContract` keeps dashboard reads and customer provisioning independent of the client; `AppServiceProvider` binds it to the live `WhmcsApi` implementation.

**Live actions currently used:** `AddClient`, `GetClientsDetails`, `UpdateClient`, `GetClientsProducts`, `GetClientsDomains`, `GetProducts`, `GetTLDPricing`, `GetInvoices`, `GetInvoice`, `GetOrders`, `GetTransactions`, `GetPaymentMethods`, `GetTickets`, `GetTicket`, `GetSupportDepartments`, `OpenTicket`, `AddTicketReply`, `GetTicketAttachment`, `GetAnnouncements`. Service/domain reads use the documented ID filters with the authenticated user's `clientid`. Invoice history uses `GetInvoices` scoped to `userid`, and invoice detail verifies `GetInvoice.userid`. Ticket detail verifies `GetTicket.userid` before replies or attachments are shown or mutated.

- Provisioning (`CustomerProvisioner`) finds a client by email, reuses it or calls `AddClient`, and reconciles a lost response by re-querying.
- Dashboard reads (`WhmcsDashboardReader`) require the authenticated user's stored `whmcs_customer_id`; customer responses must match that ID. `GetInvoices` is queried for `Unpaid`, `Overdue` and `Payment Pending`, deduplicated and limited.
- Responses are mapped to DTOs with strict shape/date/amount validation; malformed or error responses raise `WhmcsApiException`. Credentials and full payloads are never logged.
- Legacy API authentication: use a dedicated API role with least privilege for the actions actually enabled, plus IP restriction: https://developers.whmcs.com/api/authentication/
- WHMCS REST API v2 has no documented server-wide admin read coverage, so it is not used here: https://developers.whmcs.com/rest-api/authentication.md
- Invoice links point to the configured WHMCS base URL (`viewinvoice.php?id=...`); no payment processing or invoice duplication happens in the portal.
- The store reads catalog/pricing/configuration from `GetProducts` and domain registration/transfer availability from `GetTLDPricing`. Order review hands off via documented WHMCS cart query parameters. The portal does not call `AddOrder` because WHMCS requires a subsequent explicit `AcceptOrder`; WHMCS's own checkout completes the customer-facing order flow.
- Payments use `GetPaymentMethods`, customer-scoped `GetInvoices`, and `GetTransactions`. The portal links to the configured WHMCS invoice page and never records payment results from a browser redirect.
- Support creation/replies/attachment transfers use `OpenTicket`, `AddTicketReply`, and `GetTicketAttachment`. Set `WHMCS_SUPPORT_DEPARTMENT_IDS` to a comma-separated allowlist of public department IDs; without it, live ticket creation is disabled. `GetTicket` ownership is verified before reading or mutating a ticket. Private notes are never returned to the portal.
- Provisioned account contact changes and verified email changes use `UpdateClient` with the mapped `clientid`. Email changes are not applied to either system until the new address follows the signed verification flow.
- Optional portal email notifications use Laravel's mail channel. Configure `PORTAL_EMAIL_NOTIFICATIONS=true` and a production mailer, then let users opt in by category. WHMCS service/billing/support events still require verified hooks or scheduled synchronization.
- WHMCS event intake uses `POST https://my.oathost.com/hooks/whmcs` (replace with the actual `APP_URL`). Configure the same random secret as `WHMCS_HOOK_SECRET` in the portal and `OATHOST_PORTAL_HOOK_SECRET` in WHMCS `configuration.php`; set `OATHOST_PORTAL_HOOK_URL` there as well. Copy `integrations/whmcs/oathost-portal-hook.php` into WHMCS `/includes/hooks/`. The hook URL must use HTTPS; for local development only, define `OATHOST_PORTAL_HOOK_ALLOW_HTTP` as `true` in WHMCS `configuration.php` to allow a local HTTP portal URL. Never enable that opt-in in production. The adapter uses documented hook points and internal `localAPI()` lookups for invoice, ticket, domain and order customer IDs; it never queries WHMCS tables directly. The request HMAC covers `<timestamp>\n<raw JSON body>` and uses `X-Oathost-Timestamp` and `X-Oathost-Signature` headers.
- Events contain no customer PII or event body. Event IDs are unique in `whmcs_events`; a minimal `event_ref` carries only a reply ID when needed for attachment/reply correlation. Duplicate deliveries are accepted and re-dispatched idempotently. Laravel processes them on the queue with retries. The scheduled reconciliation dispatcher is disabled by default; after configuring live WHMCS credentials and Redis workers, set `WHMCS_SYNC_ENABLED=true` and ensure Laravel's scheduler runs every minute.
- The scheduled pending-event dispatcher requeues events left pending/processing after a worker interruption. Completed/ignored event metadata is retained for `WHMCS_HOOK_EVENT_RETENTION_DAYS` (default 90); failed events remain for operator review.
- Reconciliation refreshes only the customer snapshot resources currently used by the portal. Orders are verified through `GetOrders`, while products/TLD prices are read through and cached briefly; product/TLD hooks invalidate that cache. The portal does not copy the full WHMCS catalog/order ledger into Laravel.

### Configuration

Configure `WHMCS_URL`, `WHMCS_API_IDENTIFIER`, and `WHMCS_API_SECRET` to connect the portal to WHMCS. After changing environment values, clear/rebuild Laravel's config cache and restart long-lived queue workers:

```sh
php artisan config:clear
# If the deployment uses cached configuration, rebuild it after updating .env:
php artisan config:cache
```

### Live verification

1. Create a WHMCS API role with the actions above and whitelist the portal's IP if applicable.
2. Configure the `WHMCS_*` values in `.env`, then clear/rebuild config cache and restart workers.
3. Verify `/up`, live provisioning and a populated `/dashboard`. Feature tests use `Http::fake()` for WHMCS API responses.

**Not implemented:** WHMCS hook installation/configuration on the live server, a concrete DNS provider adapter, admin area. Payments stay inside WHMCS.

## Other

## DNS provider

DNS records are not managed by WHMCS in this portal. `App\Integrations\DNS\DnsProvider` defines provider-neutral record listing and CRUD operations. The DNS record UI stays disabled unless `DNS_PROVIDER` names a concrete class implementing this contract. No provider/API is configured yet, so the adapter must be selected and reviewed before DNS writes can be enabled. Provider adapters belong in `app/Integrations/DNS`; they must verify zone ownership and never claim a change succeeded until the provider confirms it.

Payments stay inside WHMCS.
