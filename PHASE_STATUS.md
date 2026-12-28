# Phase status

## Phase 1: Laravel foundation — complete (21 December 2026)

**Objectives:** a runnable, documented Laravel foundation with PostgreSQL, Redis, queues, Blade, Livewire, Tailwind and Vite. No business modules.

**Done:** all of the above; `/up` health check; security headers; secure session defaults; JSON log channel; queue pruning schedule; tests; Boost guidelines.

**Verified in an Ubuntu 24.04 sandbox** (PHP 8.3.6, PostgreSQL 16, Redis 7.0.15, Node 22): 8 tests pass; migrations run; Vite builds; a real HTTP Livewire update works; a failing job was recorded and retried; `/up` returns 503 with Redis stopped.

**Not verified:** visual check in a browser; a web server with PHP-FPM; TLS; a production deployment; a PHP dependency security audit (run `composer audit`).

## Versions

laravel/framework 13.48.0, livewire/livewire 4.4.13, laravel/tinker 3.2.0. Dev: phpunit 12.5.50, laravel/boost 2.11.2, pint 1.33.0, mockery 1.6.15, collision 8.9.6, faker 1.24.1. Frontend: vite 8.4.5, tailwindcss 4.3.5, laravel-vite-plugin 3.2.1, concurrently 10.1.0.

## Decisions

- Redis for queue, cache and sessions, on separate logical databases.
- Own `/up` controller: 503 on failure, no error details, outside the session middleware.
- Class-based Livewire components.
- No starter kit, Sanctum, Horizon or payment packages.
- Removed skeleton items: welcome page, remote font plugin, database session and cache tables.
- `composer.lock` was generated without access to Packagist, from the packages' official GitHub tags. See below.

## First task for the next developer

With normal internet access, run `composer update`, then `composer audit` and `composer test`, and commit the refreshed lock file.

## Not implemented

Authentication workflows, dashboard, every customer module, WHMCS calls, sync and hooks, admin area, payments, CSP, CI pipeline.

## Phase 2: Authentication & Accounts — implemented, external verification pending (22 December 2026)

**Done:** unified registration and login; password reset/change; email verification; Google OAuth login with verified-email checks; queued WHMCS customer provisioning after verification and completed account details, with retry/reconciliation; TOTP 2FA with QR setup, hashed single-use recovery codes and disable/regenerate flows; active session tracking and revocation; account, details and security pages; rate limiting; validation and feature tests.

**Verified:** migrations run on `oathost_portal`; `composer test` passes with 55 tests and 213 assertions; Pint passes.

**Not verified:** browser/UI build (Node is not installed in this environment); live Google OAuth; live WHMCS provisioning; live SMTP delivery; CSP and production deployment.

**Next:** install Node and run `npm install --ignore-scripts && npm run build`, check pages in a browser, then configure Google OAuth and WHMCS API credentials for live verification.

## Versions

laravel/framework 13.48.0, livewire/livewire 4.4.13, laravel/tinker 3.2.0, laravel/socialite 5.x, pragmarx/google2fa 9.x, bacon/bacon-qr-code 3.x. Dev: phpunit 12.5.50, laravel/boost 2.11.2, pint 1.33.0, mockery 1.6.15, collision 8.9.6, faker 1.24.1. Frontend: vite 8.4.5, tailwindcss 4.3.5, laravel-vite-plugin 3.2.1, concurrently 10.1.0.

## Decisions

- Redis for queue, cache and sessions, on separate logical databases.
- Own `/up` controller: 503 on failure, no error details, outside the session middleware.
- Class-based Livewire components.
- No starter kit, Sanctum, Horizon or payment packages.
- Removed skeleton items: welcome page, remote font plugin, database session and cache tables.
- One unified portal account; customers never manage a separate WHMCS account.
- Pilot has no pre-existing WHMCS accounts. Provisioning creates a WHMCS client after email verification and account details are complete.
- WHMCS REST API v2 has no documented client creation, so provisioning uses the legacy External API `AddClient` and `GetClientsDetails` actions.
- `/dashboard` will be the authenticated post-login landing page; `/account` stays account setup/security.
- Portal account notifications will use Laravel's database `notifications` table; WHMCS announcements remain a separate external source.
- `composer.lock` was generated without access to Packagist, from the packages' official GitHub tags. See below.

## Not implemented

CSP, CI pipeline, every customer module beyond authentication/settings/dashboard, WHMCS data sync and hooks, admin area, payments.

## Phase 3: Customer Dashboard — implemented, external verification pending (22 December 2026)

**Done:** `/dashboard` is the authenticated, verified post-login landing page; `/account` remains account setup/security. Added a WHMCS legacy read layer (`GetClientsDetails`, `GetClientsProducts`, `GetClientsDomains`, `GetInvoices`, `GetTransactions`, `GetTickets`, `GetAnnouncements`) with typed DTOs and strict response validation. Added the cached dashboard data service with per-user/per-customer cache isolation, stale-while-revalidate, background refresh, locks, fallback error/empty/stale states and retry. Added the Livewire dashboard with account summary, hosting services, domains and renewals, outstanding invoices (safe WHMCS invoice links), recent payments, support tickets, portal notifications and sanitized announcements. Added Laravel database notifications for `account.verified`, `account.provisioned` and `account.provisioning_failed` with deterministic per-user event IDs to prevent duplicates. Updated login, verification, 2FA and Google redirects to `/dashboard` and applied shared portal navigation. Added `WhmcsApiContract` with a live `WhmcsApi` implementation.

**Verified:** migrations run on `oathost_portal` including `create_notifications_table`; `php artisan test --compact` passes with 102 tests and 497 assertions; Pint passes; `npm run build` passes; `/dashboard` route resolves; feature tests cover rendered cached sections, safe invoice links, sanitized announcements, notification isolation/idempotency, loading/retry flows, detail views, provisioning and production safeguards.

**Not verified:** live populated WHMCS dashboard and live provisioning (API credentials blank and the API role must include the read actions above); browser/responsive/accessibility check of the new dashboard; live Google OAuth and SMTP; CSP and production deployment.

**External follow-up:** configure the least-privilege WHMCS legacy API role and credentials, verify dashboard/provisioning and inspect the portal in a browser. Phases 4–11 have since been implemented; live WHMCS checks remain pending.

## Phase 4: Hosting Services Management — implemented, external verification pending (22 December 2026)

**Done:** added authenticated service list and per-service detail pages; service reads use `GetClientsProducts` scoped by the signed-in user's WHMCS customer ID, including an ID-filtered detail request; registration, status, plan, domain, billing cycle, due date and recurring amount are shown. Service detail links originally directed customers to the WHMCS client area for module operations and cancellation requests (subsequently replaced by portal support-ticket CTAs). Service credentials are not exposed by the portal.

**Not verified:** live WHMCS service reads, WHMCS client-area actions, and browser/responsive accessibility review.

## Phase 5: Domain Management and DNS — domain flows implemented; DNS provider selection pending (22 December 2026)

**Done:** added authenticated domain list and per-domain detail pages with registration/status, registrar, renewal and expiry data; nameservers and auto-renewal are shown only when WHMCS returns those values. Domain ownership is checked with `GetClientsDomains` using both customer and domain IDs. Domain nameservers and auto-renewal are now updated through portal forms; registrar-dependent actions use support-ticket guidance (superseded from original WHMCS links). Added a provider-neutral DNS record contract, typed record/input DTOs, provider resolver and authenticated DNS record UI supporting A, AAAA, CNAME, MX, TXT, SRV and CAA records with validation and edit/delete confirmation.

**Provider limitation:** no DNS provider or API credentials are configured. DNS operations stay disabled and clearly report that state until `DNS_PROVIDER` is set to an implementation of `App\Integrations\DNS\DnsProvider`; no placeholder DNS changes are reported as successful. The provider adapter must confirm zone ownership and enforce provider-side authorization.

**Not verified:** live WHMCS domain data, live DNS provider operations, and browser/responsive accessibility review.

**Provider follow-up:** choose and configure the DNS provider, then implement/verify its adapter. Phases 6–11 are implemented; Phase 12 is next.

## Phase 8: Payments — WHMCS-hosted flow implemented, external verification pending

**Done:** added `/payments` with activated WHMCS payment methods (`GetPaymentMethods`), outstanding invoices and statuses refreshed from WHMCS (`GetInvoices`), and recent recorded transactions (`GetTransactions`). Invoice links originally handed customers to the configured WHMCS invoice page (subsequently replaced by the portal pay page and signed payment adapter). A refresh action reloads trusted WHMCS status; the portal does not mark invoices paid, collect card/bank details or process payments. Failed or abandoned attempts remain unpaid until WHMCS reports otherwise.

**Not verified:** live payment methods, invoice checkout handoff and post-payment status refresh.

## Phase 9: Support Tickets — implemented, external verification pending

**Done:** added ticket list/detail, customer replies, ticket creation, and validated attachment upload/download through WHMCS `GetTickets`, `GetTicket`, `GetSupportDepartments`, `OpenTicket`, `AddTicketReply` and `GetTicketAttachment`. Ticket details verify the WHMCS `userid` before returning data. Private notes are not mapped or displayed. Uploads are limited to three 2 MB PDF/JPG/PNG/GIF/TXT/ZIP files. Ticket closure is now available in the portal for owned open tickets via `UpdateTicket` (superseded from the original WHMCS client-area link). Live creation requires customer-facing `WHMCS_SUPPORT_DEPARTMENT_IDS` to be configured.

**Not verified:** live ticket CRUD/attachments, department allowlist configuration and browser/accessibility review.

## Phase 10: Notifications — implemented, email delivery configuration pending

**Done:** added a notification center with history, unread counts, mark-read and mark-all-read actions, and per-category portal/email preferences for account, hosting, domains, billing, payments, support, announcements and security events. Existing account notifications remain idempotent and now include a category. Security/contact changes create portal notifications. Optional email delivery uses Laravel's mail channel only when `PORTAL_EMAIL_NOTIFICATIONS=true` and the user opts in; failed email delivery does not undo the database notification.

**Not verified:** production mail configuration and WHMCS event notifications for hosting, domains, invoices, payments, tickets and announcements. Those event sources depend on Phase 12 hooks/synchronization.

## Phase 11: Account Settings and Security — implemented, external verification pending

**Done:** added portal display-name and timezone/date/time preferences; WHMCS-owned customer contact fields update through the documented `UpdateClient` action. Added verified email-change flow: the new address must be verified before the portal email changes, and provisioned account email changes are synchronized to WHMCS first. Email changes revoke other tracked sessions. Existing password, TOTP/recovery-code, active-session and session-revocation flows remain available, with security-event notifications and links to notification preferences.

**Not verified:** live `UpdateClient` calls for contact/email changes, SMTP verification delivery, browser/responsive accessibility review and production deployment.

## Phase 12: WHMCS Integration and Synchronization — implemented, live hook installation pending

**Done:** added a signed `POST /hooks/whmcs` receiver with a shared-secret HMAC, timestamp window, payload allowlist and replay protection. Accepted hook events are stored by deterministic event ID and processed by unique, retrying queue jobs. Verified events refresh the mapped customer's portal snapshot, update WHMCS-owned contact mirrors without overwriting portal email, invalidate the product/TLD catalog cache when needed, and emit retry-safe category notifications. Added per-resource sync status/attempt/failure timestamps and bounded scheduled reconciliation/re-dispatch jobs. Added documented hook adapters for WHMCS ClientEdit, service lifecycle, invoice/payment, ticket, order, domain transfer/renewal, announcement and catalog events. Orders/products remain WHMCS-authoritative; they are verified/read-through rather than mirrored into a duplicate system.

**Configuration:** set `WHMCS_HOOK_SECRET` in the portal and the same secret in WHMCS `configuration.php` as `OATHOST_PORTAL_HOOK_SECRET`; install the included hook script from `integrations/whmcs/oathost-portal-hook.php` under WHMCS `/includes/hooks/`. Reconciliation stays disabled until `WHMCS_SYNC_ENABLED=true` is explicitly set after API credentials and queue workers are configured.

**Not verified:** live hook delivery/signature configuration, live reconciliation at production scale, and WHMCS API-role permissions for enabled read actions.

## Phase 13: Security, Performance and Production Readiness — implementation and deployment guidance complete; production validation pending

**Done:** added a nonce-based Content Security Policy for non-local environments, private/no-store caching on authenticated responses, a Redis queue retry window above the WHMCS sync worker timeout, bounded webhook/reconciliation batches, event retention, catalog cache invalidation, retry/backoff and failed-job tracking. Added deployment guidance for Nginx/PHP-FPM, TLS/trusted proxies, environment secrets, build/migrate/queue/scheduler steps, monitoring, database backup/restore and `composer audit`.

**Not verified:** `composer audit` result, browser/CSP compatibility in the deployed theme, production load and backup restore, live WHMCS webhook delivery, credentials/role, mail, DNS provider, TLS and production deployment. No production server changes were made.

## Frontend redesign Phase 2: Design system foundation — implemented (23 December 2026)

**Done:** added the Oathost design tokens in `resources/css/theme.css` (palette, type scale, radii, elevation, motion, font faces, automatic dark scheme) and imported them into Tailwind. Added config-driven portal navigation (`config/portal.php`, `config/icons.php`, `App\Support\PortalNavigation`), the base/portal/auth layouts, responsive sidebar, topbar, mobile drawer and user menu. Added shared UI components (`icon`, `button`, `icon-button`, `alert`, `avatar`, `breadcrumbs`, `page-header`, `stat-card`, `empty-state`, `skeleton`, `modal`, `pagination`), table components (`table`, `head`, `body`, `row`, `heading`, `cell`, `toolbar`), and form components (`field`, `input`, `textarea`, `select`, `checkbox`, `toggle`, `radio-group`, `file`, `actions`, `error-summary`). Restyled existing `card`, `badge` and `data-section` components to the shared tokens while preserving their public APIs. Usage examples are in `resources/views/components/README.md`.

**Verified:** `npm run build` passes; `php artisan view:cache` compiles every Blade view; Pint passes on modified PHP; `php artisan test --compact` passes with 117 tests and 714 assertions (including `DesignSystemComponentsTest`).

**Not verified:** browser/responsive/accessibility review and dark-scheme inspection of the new components. At the end of Phase 2, existing application screens still used `x-layouts::app` and the legacy portal navigation; Phase 3 below completed that migration.

## Frontend redesign Phase 3: Screen-by-screen redesign — implemented (23 December 2026)

**Done:** converted every existing authenticated screen to `x-layouts::portal` with the shared navigation and UI/table/form components: dashboard (including the Livewire overview states, polling, retry and account setup), hosting service list/detail/unavailable, domains list/detail/DNS/unavailable (including the Livewire DNS record manager), store catalog/detail/review/unavailable, billing invoice list/detail/unavailable, payments, support ticket list/create/detail/unavailable, notifications history/preferences, and account details/profile/security. Converted the public foundation-check page and its Livewire counter to `x-layouts::auth` and the shared components. Preserved routes, forms, input names, Livewire actions, status copy and test-asserted behavior. Removed the legacy `x-layouts::app` layout and `x-portal-nav` component, pointed Livewire's fallback page layout at `x-layouts::base`, and updated the component README.

**Verified:** `npm run build` passes; `php artisan view:cache` compiles all views; `vendor/bin/pint --test` passes; `php artisan test --compact` passes with 117 tests and 714 assertions; `http://100.120.135.35:8010/` returns 200 with the updated foundation page and security headers (`X-Frame-Options: DENY`); public auth routes return 200 and authenticated routes redirect guests.

**Not verified:** browser/responsive/accessibility and dark-scheme inspection of the redesigned screens against the Stitch references.

## Frontend redesign Phase 4: Shared component rollout — implemented (23 December 2026)

**Done:** added shared `x-ui.dropdown`, `x-ui.detail-list`, `x-ui.detail-item` and `x-ui.table.empty` components. Replaced the account user-menu markup with `x-ui.dropdown`, and moved repeated utility navigation/logout links into `x-portal.nav-utility` for both the desktop sidebar and mobile drawer. Replaced every raw `<dl>` summary block across dashboard, hosting, domains, store review, billing invoice, support ticket and account profile views with `x-ui.detail-list`/`x-ui.detail-item`. Migrated notification preference checkboxes to `x-form.checkbox` with a new `label-class` option and replaced raw form-card wrappers in account details, support ticket creation, DNS management and invoice filters with `x-ui.card`. Updated the DNS records table empty state and replaced the browser `wire:confirm` delete flow with `x-ui.modal` backed by locked pending-record Livewire state (`confirmDelete`, `cancelDelete`, `deletePendingRecord`); direct `deleteRecord` behavior remains available. Updated `resources/views/components/README.md` with usage guidance.

**Verified:** `npm run build` passes; `php artisan view:cache` compiles all Blade views; `vendor/bin/pint --test` passes; `php artisan test --compact` passes with 119 tests and 736 assertions. Added coverage for the new shared components and DNS modal confirmation/deletion flow.

**Not verified:** browser, responsive, keyboard/accessibility and dark-scheme review of the Phase 4 changes. No chart library or features were added; the existing Stitch references and portal screens have no chart widgets.

## Payment adapter architecture Phase 1 — implemented, external verification pending (26 December 2026)

**Done:** added the gateway-agnostic payment handoff boundary between Laravel and WHMCS. The portal now has `config/payments.php`, `.env.example` placeholders, typed payment adapter DTOs/contracts/exception, the signed `HttpPaymentAdapter`, and an `AppServiceProvider` binding. Added authenticated, throttled, configurable `payments.return` and `payments.cancel` routes, `PaymentReturnController`, and a non-mutating status view that reads owned WHMCS invoices and never marks them paid. Added `integrations/whmcs/oathost_payment_adapter/` with `bootstrap.php`, signed `api.php` (`initiate`/`status`), provider `callback.php`, add-on metadata/main file, `whmcs.json`, package/adapter READMEs, signature and URL policies, typed DTOs/contracts, registry, WHMCS environment, and `PaymentBridge`. `PaymentBridge` enforces WHMCS authority over gateway completion claims and skips duplicate recording for already-paid invoices; provider callbacks go directly to WHMCS, never Laravel. Added fake-backed feature tests for the portal client, return/cancel flows, package protocol and `PaymentBridge` authority. Updated architecture, integrations, invoices/payments, security/testing/operations, WHMCS webhook cross-reference, deployment environment/checklist and documentation index guidance.

**Verified:** `composer test` passes with 138 tests and 909 assertions; `vendor/bin/pint --dirty --format agent` completed cleanly; `PATH=/home/wanju/.local/node/bin:$PATH npm run build` passes (Vite retains the existing unresolved `/fonts/*.woff2` references); `http://100.120.135.35:8010/up` returns HTTP 200 with database and Redis checks OK; guest `/payments/return/4001` returns 302 to login.

**Not verified:** live WHMCS add-on installation/activation, live `localAPI`/gateway configuration reads, real provider adapters and credentials, public HTTPS callback base, provider callback signature verification and delivery on a deployed WHMCS, or browser/responsive review of the return/cancel pages. No concrete payment gateway adapter, payment provider credentials, public callback URL, tunnel or paid-state mutation in Laravel was added. The WHMCS payment adapter constants and portal `PAYMENT_ADAPTER_*` values remain unconfigured in the current local environments.

## Payment adapter architecture Phase 2 — implemented, external verification pending (26 December 2026)

**Done:** connected the signed gateway-agnostic adapter boundary to the portal's generic payment initiation and awaiting flow. Added `PaymentAttemptStore` for validated, user/invoice-scoped session display state and `PaymentInitiationController` for the CSRF-protected `POST /invoices/{invoice}/pay` endpoint (`billing.invoices.pay.initiate`, throttle 6/min). The pay page now renders active WHMCS payment methods as server-side initiation forms submitting only the WHMCS gateway module slug; the controller rechecks the provisioned user, owned outstanding invoice and active gateway, derives invoice/customer IDs, return/cancel URLs and an idempotency key server-side, then calls `PaymentAdapterContract::initiate()`. Pending redirects leave for the validated adapter URL, pending `await_customer` results go to the new non-confirming `GET /payments/pending/{invoice}` page (`payments.pending`, throttle 30/min), and terminal results go to return/cancel. Updated `PaymentReturnController` and the payment views for returned/cancelled/pending states, escaped adapter instructions, attempt reference details and generic initiation errors; status pages continue to read WHMCS as the sole authority. Added `PaymentInitiationFlowTest` coverage for initiation forms, ownership/server-derived fields, handoff modes, non-authoritative completion claims, gateway validation, generic failures, escaped messages and access control, plus pending-route guest coverage. Updated architecture, integrations, invoices/payments and security/testing/operations documentation. No provider-specific adapter, provider credentials, live callback base or paid-state mutation in Laravel was added.

**Verified:** `composer test` passes with 147 tests and 1003 assertions; `vendor/bin/pint --format agent` passes; `PATH=/home/wanju/.local/node/bin:$PATH npm run build` passes (Vite retains the existing unresolved `/fonts/*.woff2` references); live `http://100.120.135.35:8010/up` returns HTTP 200 with database and Redis checks OK; guest `/payments/return/4001`, `/payments/cancel/4001` and `/payments/pending/4001` each return 302 to login.

**Not verified:** live WHMCS add-on installation/activation, live `localAPI`/gateway configuration reads, end-to-end portal-to-add-on initiation, real provider adapters and credentials, public HTTPS callback base, provider callback signature verification/delivery on a deployed WHMCS, or browser/responsive review of the pay/pending/return/cancel views. The WHMCS payment adapter constants and portal `PAYMENT_ADAPTER_*` values remain unconfigured in the current local environments; automated initiation tests use fakes.

## Payment adapter architecture Phase 3 — bundled bank-transfer adapter and development verification (27 December 2026)

**Done:** added the first concrete provider adapter for the existing WHMCS `banktransfer` module. `src/Adapters/BankTransferAdapter.php` is registered by `adapters/banktransfer.php`; initiation returns pending/`await_customer` with deterministic reference `banktransfer-{invoiceId}`, a 60-second refresh suggestion, sanitized and 500-byte-bounded WHMCS `instructions` when configured, or generic safe instructions when absent. It never redirects or mutates WHMCS, does not implement provider status queries (status follows WHMCS invoice state), and rejects all callbacks with HTTP 400 because bank transfer has no signed provider callback protocol. Added package tests for instruction rendering, fallback/truncation, callback rejection and WHMCS-authoritative status. Updated the package README, adapter guide, architecture, integrations, invoices/payments, security/testing and deployment documentation.

**Development verification:** installed the package at development WHMCS `/modules/addons/oathost_payment_adapter/`, activated it through WHMCS's add-on module API (`tbladdonmodules` version `1.0.0`), and configured a local verification-only shared secret, HTTP callback base with `OATHOST_PAYMENT_ALLOW_HTTP=true`, and matching portal `PAYMENT_ADAPTER_*` values. Verified add-on status output reports configured states without printing the secret. Signed direct API checks against live WHMCS `localAPI` confirmed: unpaid invoice 3 bank-transfer initiation returns `banktransfer-3`/pending/`await_customer` with generic fallback instructions (the development Bank Transfer module has no configured `instructions`), status returns WHMCS-authoritative pending, paid invoice 1 short-circuits to `completed`, wrong client returns 404, bad signature returns 401, unsupported gateway returns 422 and bank-transfer callback returns 400. The portal's bound `HttpPaymentAdapter` completed the same live initiation and status calls successfully. Development configuration uses local HTTP only; production requires HTTPS and must not copy these verification values.

**Verified:** `composer test` passes with 150 tests and 1026 assertions; `vendor/bin/pint --format agent` passes; `PATH=/home/wanju/.local/node/bin:$PATH npm run build` passes (Vite retains the existing unresolved `/fonts/*.woff2` references); portal `/up` returns HTTP 200 with database and Redis checks OK; development WHMCS add-on reports active.

**Not verified / remaining:** production WHMCS package installation/activation and production HTTPS callback configuration; configured `banktransfer` instructions in a live environment; online provider adapter implementations (Stripe, M-Pesa, PayPal, KCB, NCBA or others), redirect checkout and provider credentials; provider callback signature validation/delivery; browser/responsive review of pay/pending/return/cancel screens; live manual payment recording and confirmation after staff mark an invoice paid in WHMCS.

## WHMCS replacement surface — portal cart/checkout, domain actions, support closure and WHMCS-link removal (27 December 2026)

**Done:** replaced customer-facing WHMCS handoffs with portal flows. Added session cart (`PortalCart`, max 20 user-scoped lines, UUID line IDs), `StoreSelectionValidator` (catalog/cycle, quantity, hostname/TLD capability, EPP required for transfer and never flashed, option/custom-field ID+value validation) and full store configuration form. `/cart` revalidates each line from live WHMCS catalog/pricing; `/checkout` revalidates, requires an active payment method and calls `WhmcsOrderCreator` (`AddOrder` with aligned item arrays, base64-serialized config options/custom fields, `noemail`/`noinvoiceemail`, first active gateway), clears the cart on success and redirects to the portal invoice/pay flow. Added `WhmcsOrderAcceptor`; verified `order.paid` events for owned pending orders call `AcceptOrder` (`autosetup=true`, `sendemail=false`, `sendregistrar=true`) with queue retry on failure. Added portal domain nameserver updates (`DomainUpdateNameservers`) and auto-renewal toggles (`UpdateClientDomain`) with ownership/validation/redirect-to-tab behavior; security/privacy/contacts/advanced and transfer flows now use support-ticket CTAs and never display or store EPP/auth codes. Added support ticket create prefills (`subject`/`message`) and owned-ticket close (`UpdateTicket` `status=Closed`, idempotent). Removed customer-facing WHMCS wording/links across hosting, domains, store, support, account and notifications; removed `store.review` and its view; kept `WhmcsUrlBuilder` only for server-side invoice PDF retrieval. Added the Cart navigation item (`receipt_long`) and extended `FakesWhmcsHttp` for order, ticket and domain updates.

**Verified:** `php artisan test` passes with 155 tests / 1134 assertions (including new/updated store cart/checkout/AddOrder payload, cart revalidation, domain nameserver/renewal, support prefill/close, `order.paid` acceptance and no-WHMCS-wording assertions); `vendor/bin/pint --format agent` passes; `PATH=/home/wanju/.local/node/bin:$PATH npm run build` passes (existing unresolved `/fonts/*.woff2` references remain); PHP lint passed on modified/new PHP files. Customer-view grep shows no WHMCS wording/URLs outside non-rendered component README examples.

**Not verified / remaining:** live development-WHMCS checkout (`AddOrder` → invoice pay → paid event → `AcceptOrder`/provisioning) and live hook delivery; option/custom-field data for development products is empty, so live configured-order testing needs a product with options; portal credential delivery for provisioned services remains unimplemented because WHMCS welcome emails are suppressed; online payment providers (M-Pesa/KCB/NCBA/Stripe/PayPal) remain unimplemented; production add-on/hook installation, public HTTPS callback base, deployment and browser/responsive/accessibility verification remain pending. Legacy phased notes above describe earlier states where superseded by this section.
