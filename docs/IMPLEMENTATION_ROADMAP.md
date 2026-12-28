# Implementation roadmap

Status: Phases 1–13 are implemented; production and live service validation remain. DNS record operations require a configured provider adapter, support ticket creation requires a customer-facing department allowlist, and notification email requires mail configuration.

## Confirmed Phase 3 decisions

- `/dashboard` is the authenticated post-login landing page.
- `/account` remains the account setup/details and security summary area.
- Add Laravel's database `notifications` table for portal account events, separate from WHMCS announcements.

## Phase 3 — Customer Dashboard

### 3.1 WHMCS dashboard read contract

- Verify WHMCS 9+ REST v2 and legacy API coverage for customer summary, hosting services, domains, renewals, invoices, transactions/payments, support tickets and announcements.
- Extend `app/Integrations/WHMCS` with isolated read methods, typed DTOs/mappers, error mapping and response validation.
- Document the least-privilege API role/actions required; never access the WHMCS database.
- Add HTTP-fake contract tests for success, empty, malformed, error and timeout responses.
- Exit: stable read layer with no dashboard UI or direct HTTP calls outside the integration layer.

### 3.2 Dashboard data service, caching and synchronization

- Add a dashboard service returning section-based data with statuses: ready, empty, stale, error and loading.
- Cache snapshots in Redis keyed by Laravel user and `whmcs_customer_id`, with configurable TTLs.
- Use stale-while-revalidate, cache locks and a unique queued refresh job to avoid duplicate or excessive WHMCS calls.
- Keep stale data available when WHMCS fails and expose last-updated/error metadata.
- Add tests for cache hits, refresh, stale fallback, lock contention, failure and cross-account isolation.
- Exit: dashboard data resolves reliably without calling WHMCS on every page request.

### 3.3 `/dashboard`, post-login routing and account summary

- Add authenticated, verified `/dashboard` as the post-login landing page; keep `/account` for account setup and security.
- Update login, email-verification, two-factor and existing-access redirects and tests to use `/dashboard` where appropriate.
- Add provisioning guards and clear states for unprovisioned, queued, provisioning, failed and provisioned accounts.
- Build class-based Livewire dashboard shell, navigation and account summary with shared Tailwind UI components.
- Enforce access only through the authenticated user's mapped WHMCS customer ID.
- Exit: `/dashboard` renders for provisioned users and safe setup/error states for other users.

### 3.4 Hosting and domain overview

- Show active and suspended hosting service summaries: product, associated domain, status, billing cycle, next due date and recurring amount.
- Show registered domains and upcoming domain renewals.
- Limit previews on the dashboard; full management remains Phase 4/5 scope.
- Add ownership, empty-state, stale-state and failure-state tests.
- Exit: hosting and domain sections show only the authenticated customer's data.

### 3.5 Billing overview

- Show outstanding invoices and recent payments from WHMCS.
- Link customers to the existing WHMCS invoice/payment flow where available.
- Do not implement payment gateways, payment processing or duplicate invoice records.
- Add currency/date formatting, safe link handling and failure/empty-state tests.
- Exit: read-only billing overview with safe links to WHMCS.

### 3.6 Support, account notifications and announcements

- Show open support tickets from WHMCS.
- Add Laravel's `notifications` database table and portal notification classes for account events, keeping them separate from WHMCS announcements.
- Display recent portal notifications and sanitized WHMCS announcements.
- Avoid duplicate notifications when events or jobs are retried.
- Add authorization, sanitization, empty-state and notification tests.
- Exit: support, account notifications and announcements render safely and belong to the correct customer.

### 3.7 Hardening, documentation and acceptance

- Add Livewire loading/retry states, responsive and accessibility checks, and log/cache redaction checks.
- Run full tests, Pint, frontend build and browser verification.
- Update `PHASE_STATUS.md`, `DATABASE.md`, `ARCHITECTURE.md` and integration documentation as needed.
- Live populated-dashboard verification requires configured WHMCS API credentials; until then, fixture-backed tests and setup/error states are verifiable.
- Exit: Phase 3 acceptance criteria are met and documented.

## Phase 4 — Hosting services management

Authenticated service list and per-service detail pages are implemented. Each lookup is scoped to the user's mapped WHMCS customer ID; service changes/cancellations are requested through prefilled portal support tickets (no WHMCS links). Live WHMCS verification remains pending.

## Phase 5 — Domain management and DNS

Authenticated domain list/detail pages are implemented with portal nameserver and auto-renewal updates; registrar-dependent actions use prefilled support tickets. DNS record CRUD is routed through `App\Integrations\DNS\DnsProvider`; the interface and UI are ready, but operations remain disabled until a provider implementation and credentials are selected/configured.

## Phase 6 — Store and ordering

Product information, billing cycles, options/custom fields, domain choices, session cart and validated checkout are implemented from WHMCS catalog APIs. Checkout calls WHMCS `AddOrder` and paid pending orders are accepted with `AcceptOrder` on verified `order.paid` events; the portal handles checkout UI and payment initiation while WHMCS remains billing/order authority. Live checkout verification remains pending.

## Phase 7 — Invoices and billing

Invoice history, status filters, pagination, bounded search, line-item details, outstanding balances, PDF downloads and the portal pay flow are implemented. Invoice detail verifies the returned `userid` before showing data; no customer-facing WHMCS links are rendered. No payment processing or invoice copies are added.

## Phase 8 — Payments

The portal displays WHMCS-enabled payment methods, outstanding invoices and recorded transactions. Customers pay through the portal pay page and signed WHMCS payment adapter. Invoice status is fetched from WHMCS; no payment credentials or gateway processing are handled by Laravel.

## Phase 9 — Support tickets

Ticket lists, ownership-checked details, ticket creation with context prefills, replies, attachment transfers and closing owned tickets use WHMCS APIs. Only configured customer-facing departments are available for ticket creation. Private ticket notes are omitted.

## Phase 10 — Notifications

The portal notification center supports history, unread counts, read actions and per-category portal/email preferences. Email delivery is opt-in and gated by `PORTAL_EMAIL_NOTIFICATIONS`. WHMCS-originated notifications depend on verified hooks or synchronization work in Phase 12.

## Phase 11 — Account settings and security

Portal display name, timezone and date/time preferences are editable. WHMCS-owned contact fields and verified email changes are synchronized via `UpdateClient`; security settings continue to manage password, TOTP, recovery codes and active sessions.

## Phase 12 — WHMCS integration and synchronization

WHMCS hooks post a minimal HMAC-signed event envelope to `/hooks/whmcs`; event IDs are persisted uniquely and processed asynchronously. Event processing validates client/resource ownership through the WHMCS API, updates mirrored contact data, refreshes the per-customer dashboard cache, sends idempotent notifications, and tracks sync states. A bounded scheduled job revalidates provisioned customer dashboards. Products and orders remain read-through/WHMCS-owned rather than being duplicated locally; verified `order.paid` events accept owned pending orders via `AcceptOrder`.

## Phase 13 — Security, performance and production readiness

Added CSP nonce support, private/no-store authenticated responses, request throttles, bounded uploads and queues, query/cache optimizations, webhook replay protection, sync/event retention, and deployment/backups/monitoring guidance. Browser verification, audits, live integration setup, production load tests and deployment remain environment-specific validation tasks.

## Later phases (from the master prompt)
