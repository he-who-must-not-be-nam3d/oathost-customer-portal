# Architecture

## Applications

| Application | Technology | Responsibility |
|---|---|---|
| Public website | Next.js (separate, untouched) | Marketing and catalogue |
| Customer portal | This repository | Customer-facing management |
| Business engine | WHMCS | Billing, orders, hosting, domains, support |

## Responsibilities

- **Laravel:** routing, authentication, authorization, business logic, persistence, integrations, jobs, notifications, security.
- **Blade:** layouts (`resources/views/layouts`), pages and shared components (`resources/views/components`).
- **Livewire:** interactive UI. Class-based components in `app/Livewire`, views in `resources/views/livewire`. This is set in `config/livewire.php`; Livewire 4's default single-file format is deliberately not used, to keep PHP logic in testable classes.
- **Alpine:** bundled with Livewire. Never install or start it separately.
- **PostgreSQL:** application-owned data (see `DATABASE.md`).
- **Redis:** queues, cache, sessions. Separate logical databases so `cache:clear` cannot remove jobs or sessions. It is not a system of record.
- **Queues:** anything slow or calling an external API.
- **WHMCS:** authoritative for commercial records and payments. No custom payment code exists or is planned.

## Where code goes

| Path | Use | Exists now |
|---|---|---|
| `app/Http/Controllers`, `Middleware` | Thin HTTP layer | Yes |
| `app/Livewire/<Module>` | Interactive UI | Yes (`System`, `Dashboard`, `Domains`) |
| `app/Models` | Eloquent models | Yes |
| `app/Integrations/WHMCS`, `DNS` | External API code | Yes (WHMCS and provider-neutral DNS contract; DNS provider not selected) |
| `app/Services/<Module>` | Application operations | Yes (`Account`, `Dashboard`, `Notifications`, `Security`) |
| `app/Actions` | Single-purpose operations, if clearer than a service | Create when needed |
| `app/Policies`, `Events`, `Listeners`, `Jobs` | Laravel conventions | Create when needed |
| `app/Support` | Small shared helpers | Create when needed |

Planned modules: Dashboard, Authentication & Accounts, Hosting Services, Domains, Store & Ordering, Invoices & Billing, Payments, Support Tickets, Notifications, Account Settings, WHMCS Sync. Group by module name inside the directories above.

## Rules

1. No business logic in controllers, Blade or Livewire views. Components validate, authorize, then call a service.
2. Validate with Form Requests or Livewire validation. Authorize with policies.
3. Livewire public properties are user-controlled input. Lock identifiers (`#[Locked]`) and re-authorize in every action.
4. Only `App\Integrations\*` talks to external systems.
5. Follow Laravel conventions before adding abstractions. No speculative interfaces or repositories.

## Security defaults

- Sessions: Redis, encrypted, HTTP-only, SameSite=Lax, host-only, Secure in production.
- CSRF protection is Laravel's default and is not disabled anywhere.
- Trusted hosts come from `APP_URL` (and its subdomains) outside local and testing. A monitor calling `/up` must use that hostname.
- Proxies are trusted only if listed in `TRUSTED_PROXIES`.
- `AddSecurityHeaders` sets nosniff, frame denial, referrer policy, a nonce-based Content-Security-Policy outside local/testing, private/no-store for authenticated responses, and HSTS on HTTPS. The CSP permits same-origin scripts and the nonce required by Livewire; `unsafe-eval` remains for Alpine's expression runtime and must be checked in a browser before deployment.
- Production: HTTPS URLs forced, destructive database commands blocked.

## Authentication

Native session guards plus `laravel/socialite` (Google), `pragmarx/google2fa` and `bacon/bacon-qr-code`. `User` implements `MustVerifyEmail`; `AccountStatus` and `ProvisioningStatus` are enums. Password and Google accounts are unified by email; password is nullable for Google-only accounts. `LoginService` handles 2FA challenge handoff and session regeneration. `TrackUserSession` and `EnsureAccountActive` are registered on the `web` group. `WhmcsCustomerProvisioner` is bound to `CustomerProvisioner` and uses the legacy WHMCS `includes/api.php` actions `GetClientsDetails` and `AddClient`; provisioning is dispatched by `ProvisionWhmcsCustomer` after verification and completed account details.

## Dashboard

- `/dashboard` (auth + verified) renders the class-based `App\Livewire\Dashboard\DashboardOverview`; login, verification, 2FA and Google redirects target it.
- `DashboardDataService` caches an array snapshot in Redis keyed by user and WHMCS customer, with fresh/stale/loading/empty/error section states, stale-while-revalidate refresh, a cache lock and a `ShouldBeUnique` job (`RefreshDashboardSnapshot`). Cached data is disposable; WHMCS remains authoritative.
- `WhmcsDashboardReader` is the only dashboard caller of WHMCS; it and customer provisioning depend on `WhmcsApiContract`. `AppServiceProvider` selects the live API client or static demo driver using `WHMCS_DRIVER`; fake mode is the local default and is rejected in production. `DashboardPresenter` formats presentation data, `WhmcsUrlBuilder` produces safe invoice URLs and `AnnouncementSanitizer` converts WHMCS announcement HTML to plain text.
- `WHMCS_DEMO_SCENARIO` selects static response fixtures, including active, empty, suspended, billing, renewals, tickets, API-error and unavailable states. The fake driver also provides invoice line items and ticket replies for detail-view work without rebuilding the dashboard.
- Portal account notifications use Laravel's database `notifications` table via `PortalNotifier`/`PortalAccountNotification`, with deterministic UUIDs per user and event. They are kept separate from WHMCS announcements. Livewire polls while setup/refresh is active and offers retry on stale/error states.
- Known limitation: `AddClient` and the dashboard read actions use the legacy API because REST API v2 does not expose the required admin read/provisioning surface. WHMCS hooks and scheduled reconciliation are later work.

## Hosting services and domains

- `/services` and `/services/{service}` read from `GetClientsProducts`; each detail query includes both `clientid` and `serviceid`, and the returned service ID is checked before rendering.
- `/domains` and `/domains/{domain}` read from `GetClientsDomains`; detail queries include both `clientid` and `domainid`. Domain operations that WHMCS/registrar modules support are handed off to the WHMCS client area. Service credentials and EPP/authentication codes are not exposed by the portal.
- `/domains/{domain}/dns` rechecks domain ownership before every Livewire operation. Generic DNS CRUD is behind `App\Integrations\DNS\DnsProvider`. No provider is configured, so changes are disabled until a concrete adapter is selected and credentials are supplied.

## Store and billing

- `/store` reads product descriptions, cycles, prices and order-form configuration from WHMCS `GetProducts`, using the authenticated customer's currency. Domain registration/transfer options are checked against `GetTLDPricing`.
- The order review validates the selected catalog product/cycle and builds the documented WHMCS cart URL. The portal does not call `AddOrder` (which requires a separate explicit `AcceptOrder`) or create a parallel order process; WHMCS handles final options, price, checkout, order submission and confirmation.
- `/invoices` uses `GetInvoices` with the signed-in `userid`; `/invoices/{invoice}` uses `GetInvoice` and verifies `userid` before returning detail data. Invoice payment instructions remain on the configured WHMCS invoice page.

## Payments and support

- `/payments` displays activated gateways from `GetPaymentMethods`, outstanding invoice states from `GetInvoices`, and recorded transactions from `GetTransactions`. Payment handoff is to WHMCS's configured invoice view; a browser return alone never changes payment state.
- Support ticket lists are queried with the mapped `clientid`. Ticket detail reads (`GetTicket`) verify the returned `userid`; replies and attachments re-check ticket ownership before calling `AddTicketReply` or `GetTicketAttachment`. Only reply attachments are exposed; WHMCS ticket notes remain private.
- Ticket creation uses `OpenTicket` only for IDs in `WHMCS_SUPPORT_DEPARTMENT_IDS`. Ticket closure is left to WHMCS's client-area policy rather than an admin API status update.

## Notifications and account preferences

- Portal notifications use Laravel's database notification table with deterministic IDs for retry-safe events. The notification center applies each user's portal-category preferences to history and unread counts. Email delivery is a separate opt-in category channel, globally gated by `PORTAL_EMAIL_NOTIFICATIONS` and the configured Laravel mailer.
- Portal profile name/timezone/date/time settings belong to Laravel. Billing/contact fields belong to WHMCS and are updated through `UpdateClient`. Email changes remain pending until the new mailbox is verified; provisioned accounts are synced to WHMCS before the portal address is changed.

## WHMCS events and synchronization

- `POST /hooks/whmcs` is outside session/CSRF middleware and requires an HMAC-SHA256 signature over the timestamp and exact raw request body. It enforces a short timestamp window, strict event/resource allowlists and a unique event ID before queuing work.
- The WHMCS-side adapter sends only event names, customer/resource IDs, event IDs, timestamps and an optional reply reference ID; it does not send ticket text, contact fields, invoice amounts, API credentials or other PII. The adapter lives in `integrations/whmcs/oathost-portal-hook.php` for manual installation in WHMCS `/includes/hooks/`.
- `ProcessWhmcsEvent` verifies mapped customer/resource ownership through the WHMCS API, updates only WHMCS-owned contact mirrors, invalidates affected read-through caches, refreshes the dashboard asynchronously and emits idempotent portal notifications. Event rows retain status/attempt/error-class metadata, not request bodies.
- `whmcs_sync_states` tracks resource and dashboard synchronization attempts/success/failure per portal account. A bounded hourly dispatcher queues stale provisioned accounts for reconciliation when `WHMCS_SYNC_ENABLED=true`; jobs use unique IDs, retries and backoff.
