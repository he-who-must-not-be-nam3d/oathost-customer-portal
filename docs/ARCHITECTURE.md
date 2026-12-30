# Architecture

## Applications

| Application | Technology | Responsibility |
|---|---|---|
| Public website | Next.js (separate, untouched) | Marketing and catalogue |
| Customer portal | This repository | Customer-facing management |
| Business engine | WHMCS | Billing, payments, orders, hosting, domains, support |

## Responsibilities

- **Laravel:** routing, authentication, authorization, business logic, persistence, integrations, jobs, notifications, security.
- **Blade:** layouts (`resources/views/layouts`), pages and shared components (`resources/views/components`).
- **Livewire:** interactive UI. Class-based components in `app/Livewire`, views in `resources/views/livewire`. This is set in `config/livewire.php`; Livewire 4's default single-file format is deliberately not used, to keep PHP logic in testable classes.
- **Alpine:** bundled with Livewire. Never install or start it separately.
- **PostgreSQL:** application-owned data (see `DATABASE.md`).
- **Redis:** queues, cache, sessions. Separate logical databases so `cache:clear` cannot remove jobs or sessions. It is not a system of record.
- **Queues:** anything slow or calling an external API.
- **WHMCS:** authoritative for commercial records and payments. Gateway credentials, provider modules and payment confirmation live only in WHMCS. The portal initiates payment handoffs through a signed WHMCS payment adapter and never confirms payments itself. Manual `banktransfer`, Paystack hosted-checkout and M-Pesa STK Push adapters are implemented in the WHMCS add-on; Paystack/M-Pesa provider tests and live callback delivery remain pending.

## Where code goes

| Path | Use | Exists now |
|---|---|---|
| `app/Http/Controllers`, `Middleware` | Thin HTTP layer | Yes |
| `app/Livewire/<Module>` | Interactive UI | Yes (`System`, `Dashboard`, `Domains`) |
| `app/Models` | Eloquent models | Yes |
| `app/Integrations/WHMCS`, `DNS` | External API code | Yes (WHMCS API, signed payment adapter client, provider-neutral DNS contract; DNS provider not selected) |
| `integrations/whmcs` | WHMCS-side hook and payment adapter packages | Yes (portal hook and `oathost_payment_adapter` package) |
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
- `WhmcsDashboardReader` is the only dashboard caller of WHMCS; it and customer provisioning depend on `WhmcsApiContract`, which `AppServiceProvider` binds to the live `WhmcsApi` client. `DashboardPresenter` formats presentation data, `WhmcsUrlBuilder` builds the internal invoice-PDF endpoint used server-side by `WhmcsInvoicePdfReader` (never exposed as a customer link) and `AnnouncementSanitizer` converts WHMCS announcement HTML to plain text.
- Portal account notifications use Laravel's database `notifications` table via `PortalNotifier`/`PortalAccountNotification`, with deterministic UUIDs per user and event. They are kept separate from WHMCS announcements. Livewire polls while setup/refresh is active and offers retry on stale/error states.
- Known limitation: `AddClient` and the dashboard read actions use the legacy API because REST API v2 does not expose the required admin read/provisioning surface. WHMCS hooks and scheduled reconciliation are later work.

## Hosting services and domains

- `/services` and `/services/{service}` read from `GetClientsProducts`; each detail query includes both `clientid` and `serviceid`, and the returned service ID is checked before rendering. Change/upgrade and cancellation requests use prefilled portal support-ticket links instead of WHMCS client-area links; service credentials are not exposed by the portal.
- `/domains` and `/domains/{domain}` read from `GetClientsDomains`; detail queries include both `clientid` and `domainid`. Customers can update nameservers (`DomainUpdateNameservers`) and auto-renewal (`UpdateClientDomain`) through owned, validated portal forms; registrar lock/contacts/EPP/glue/forwarding actions use support-ticket guidance because they need registrar-specific handling. Service credentials and EPP/authentication codes are never displayed or stored by the portal.
- `/domains/{domain}/dns` rechecks domain ownership before every Livewire operation. Generic DNS CRUD is behind `App\Integrations\DNS\DnsProvider`. No provider is configured, so changes are disabled until a concrete adapter is selected and credentials are supplied.

## Store and billing

- `/store` reads product descriptions, cycles, prices and order-form configuration from WHMCS `GetProducts`, using the authenticated customer's currency. Domain registration/transfer options are checked against `GetTLDPricing`.
- `/store/{product}` renders the complete portal configuration form (billing cycle, quantity, domain option/name, EPP, config options and custom fields) and posts to `/cart/{product}`. `StoreSelectionValidator` revalidates the catalog selection, TLD capability, hostname, option/custom-field IDs and values on add and again on cart/checkout. `PortalCart` stores only product IDs/selections in user-scoped session state (max 20 lines); EPP codes are not flashed to old input.
- `/cart` and `/checkout` re-fetch and revalidate catalog/products/pricing before rendering or submitting. Checkout calls `WhmcsOrderCreator::create()` (`AddOrder`) with aligned item arrays (pid, qty, domain, billingcycle, domaintype, regperiod, eppcode, base64-serialized configoptions/customfields), `noemail=true`, `noinvoiceemail=true`, and the first active `GetPaymentMethods` gateway as paymentmethod. The cart is cleared only after a successful order response; the customer is redirected to the portal invoice/payment flow.
- `WhmcsOrderAcceptor` calls `AcceptOrder` (`autosetup=true`, `sendemail=false`, `sendregistrar=true`) when a verified `order.paid` event arrives for an owned pending `WhmcsOrder`. This preserves WHMCS as order/billing authority while allowing the portal to drive checkout and automatic provisioning.
- `/invoices` uses `GetInvoices` with the signed-in `userid`; `/invoices/{invoice}` uses `GetInvoice` and verifies `userid` before returning detail data. Customers pay through `/invoices/{invoice}/pay` and the signed payment adapter flow below; no customer-facing WHMCS invoice/client-area links are rendered.

## Payments and support

- `/payments` displays activated gateways from `GetPaymentMethods`, outstanding invoice states from `GetInvoices`, and recorded transactions from `GetTransactions`. Payment handoff is through the signed WHMCS payment adapter described below; a browser return alone never changes payment state.
- **Portal initiation:** `/invoices/{invoice}/pay` lists the active WHMCS methods and posts only the selected module slug to `POST /invoices/{invoice}/pay` (`billing.invoices.pay.initiate`, CSRF, `throttle:6,1`). `PaymentInitiationController` rechecks the provisioned user, owned outstanding invoice and currently active gateway, then calls the adapter with server-derived invoice/customer IDs, configured return/cancel URLs and a generated idempotency key. Pending redirect results leave for the adapter's validated HTTP(S) URL; pending customer-action results go to `/payments/pending/{invoice}`; terminal results go to return/cancel. Invalid/paid/foreign/inactive-gateway requests never call the adapter.
- **Attempt display state:** `PaymentAttemptStore` keeps the latest reference, gateway and adapter message per portal user/invoice in the server-side session for display only. It validates stored shapes and user ownership on read. It is never payment authority and does not survive as a business record.
- **Payment adapter boundary:** `App\Integrations\WHMCS\Payments\PaymentAdapterContract` is bound to `HttpPaymentAdapter`, which calls the configured WHMCS adapter URL with a timestamp and HMAC-SHA256 signature over the raw JSON body. Its request/response DTOs enforce the gateway slug, URL, reference, action and status contracts. The adapter URL and shared secret are server-side integration values; gateway credentials remain in WHMCS.
- **Return/cancel/pending pages:** `/payments/return/{invoice}`, `/payments/cancel/{invoice}` (configurable via `PAYMENT_RETURN_PATH` and `PAYMENT_CANCEL_PATH`) and `/payments/pending/{invoice}` (`throttle:30,1`, authenticated/verified/setup group) read WHMCS invoice ownership and status through `WhmcsBillingReader`. They only report current state, never mark paid, and render the shared unavailable view on WHMCS failure. Unprovisioned users are redirected by the setup middleware; foreign/missing invoices return 404.
- **WHMCS add-on:** `integrations/whmcs/oathost_payment_adapter/` provides signed `api.php` endpoints for `initiate`/`status`, a provider callback entry point `callback.php`, a gateway adapter registry, `PaymentBridge`, the manual `banktransfer` adapter, the Paystack hosted-checkout adapter under `adapters/paystack.php` and the M-Pesa STK Push adapter under `adapters/mpesa.php`. Provider callbacks go directly to WHMCS, never through Laravel. `PaymentBridge` enforces WHMCS authority: paid invoices short-circuit as completed, unpaid invoices override gateway completion claims, callback ownership is verified before recording, and already-paid callbacks are acknowledged without duplicate recording. The bank-transfer adapter returns pending customer instructions and rejects callbacks; the Paystack adapter verifies signed webhooks and Paystack transaction status before WHMCS records a payment. The M-Pesa adapter uses the active custom WHMCS `mpesa` module's Daraja configuration, sends STK Push to the invoice-panel phone (or the WHMCS client phone when omitted) with the module callback token, validates callback receipt/amount against its own `mod_oathost_mpesa_attempts` table and records through `AddInvoicePayment`. Paystack/M-Pesa automated provider tests and live callback verification are pending.
- **Adapter configuration:** portal `.env` uses `PAYMENT_ADAPTER_URL`, `PAYMENT_ADAPTER_SECRET`, `PAYMENT_ADAPTER_ALLOW_HTTP`, timeout values and route paths (see `config/payments.php` and `.env.example`). WHMCS `configuration.php` uses `OATHOST_PAYMENT_ADAPTER_SECRET`, optional `OATHOST_PAYMENT_CALLBACK_BASE_URL`, local-only `OATHOST_PAYMENT_ALLOW_HTTP` and time tolerance (see the package README). Public callback base URLs require HTTPS; the local development verification environment uses an explicit HTTP opt-in and never represents production configuration.
- Support ticket lists are queried with the mapped `clientid`. Ticket detail reads (`GetTicket`) verify the returned `userid`; replies and attachments re-check ticket ownership before calling `AddTicketReply` or `GetTicketAttachment`. Only reply attachments are exposed; WHMCS ticket notes remain private.
- Ticket creation uses `OpenTicket` only for departments returned by WHMCS, optionally restricted to IDs in `WHMCS_SUPPORT_DEPARTMENT_IDS`. Ticket creation accepts bounded `subject`/`message` query prefills for service/domain/support context. Customers can close their own open ticket via `UpdateTicket` (`status=Closed`); `WhmcsSupportReader::closeTicket` verifies ownership and treats already-closed tickets idempotently. Closed tickets hide reply/close controls.

## Notifications and account preferences

- Portal notifications use Laravel's database notification table with deterministic IDs for retry-safe events. The notification center applies each user's portal-category preferences to history and unread counts. Email delivery is a separate opt-in category channel, globally gated by `PORTAL_EMAIL_NOTIFICATIONS` and the configured Laravel mailer.
- Portal profile name/timezone/date/time settings belong to Laravel. Billing/contact fields belong to WHMCS and are updated through `UpdateClient`. Email changes remain pending until the new mailbox is verified; provisioned accounts are synced to WHMCS before the portal address is changed.

## WHMCS events and synchronization

- `POST /hooks/whmcs` is outside session/CSRF middleware and requires an HMAC-SHA256 signature over the timestamp and exact raw request body. It enforces a short timestamp window, strict event/resource allowlists and a unique event ID before queuing work.
- The WHMCS-side adapter sends only event names, customer/resource IDs, event IDs, timestamps and an optional reply reference ID; it does not send ticket text, contact fields, invoice amounts, API credentials or other PII. The adapter lives in `integrations/whmcs/oathost-portal-hook.php` for manual installation in WHMCS `/includes/hooks/`.
- `ProcessWhmcsEvent` verifies mapped customer/resource ownership through the WHMCS API, updates only WHMCS-owned contact mirrors, invalidates affected read-through caches, refreshes the dashboard asynchronously and emits idempotent portal notifications. For `order.paid`, an owned pending order is accepted through `WhmcsOrderAcceptor`; acceptance failures bubble so the queue retries. Event rows retain status/attempt/error-class metadata, not request bodies.
- `whmcs_sync_states` tracks resource and dashboard synchronization attempts/success/failure per portal account. A bounded hourly dispatcher queues stale provisioned accounts for reconciliation when `WHMCS_SYNC_ENABLED=true`; jobs use unique IDs, retries and backoff.
