# 14. Security, testing and operations

## Security model

### Boundaries

- The portal owns Laravel identity, preferences, notifications, sessions and sync metadata. WHMCS owns commercial data and payments. Never connect to the WHMCS database, read its credentials from portal code, or reimplement billing/accounting logic.
- All WHMCS access goes through `App\Integrations\WHMCS` (including `PaymentAdapterContract`/`HttpPaymentAdapter`) and `WhmcsApiContract` (bound to `WhmcsApi`). All DNS provider access goes through `App\Integrations\DNS\DnsProvider`. No other layer talks to external systems.
- WHMCS API credentials, hook secret, payment adapter shared secret, Google client secret, app key, DB/Redis passwords and mail credentials live only in server-side `.env`/config. Gateway provider credentials stay in WHMCS configuration. None of these values may be passed to Blade/JavaScript, logged, placed in notifications or committed.
- Payment card data is never collected or processed by this portal. Payment handoff uses the signed WHMCS payment adapter; provider callbacks go directly to the WHMCS add-on and never pass through Laravel. `WhmcsUrlBuilder` is used only server-side for owned invoice PDF retrieval, never as a customer-facing link. Portal initiation posts only a WHMCS gateway module slug; invoice/customer IDs, amounts, callback URLs and idempotency keys are server-derived. Redirects use only an HTTP(S) provider URL returned by the trusted adapter, never a client-supplied URL. Adapter instructions shown on the pending page are HTML-escaped, and session attempts are display-only state scoped to the portal user and invoice.

### Order, domain and support mutations

- Cart/checkout selections are revalidated from WHMCS catalog/pricing on add, cart render and checkout; price/amount inputs are never accepted from the request. `AddOrder` payloads are built server-side from validated line data with aligned arrays and base64-serialized option/custom-field maps. The cart stores selections only in user-scoped session state and is cleared after successful order creation. `order.paid` acceptance re-verifies order ownership and pending status before calling `AcceptOrder`; failures retry through the queue.
- Domain nameserver/auto-renewal updates and ticket closure re-check WHMCS ownership through the authenticated customer ID, validate inputs/allowlists, log only safe IDs/exception classes, and return generic errors. EPP/auth codes are excluded from flashed/old input and never rendered after submission.
- Tests for these flows use `Http::fake()` via `tests/Support/FakesWhmcsHttp.php`; fake handlers mutate referenced fixtures for post-write read checks.

### Authentication and sessions

- Session auth uses Laravel guards; Google users can have no password. `LoginService` centralizes 2FA handoff, session regeneration and post-login redirects. `EnsureAccountActive` rejects inactive accounts on every web request. `EnsureAccountSetup` restricts verified-but-unprovisioned users to account setup routes.
- `TrackUserSession` records a hash of each session ID in `user_sessions` and rejects revoked/mismatched sessions by logging out and invalidating. Password changes, resets, 2FA disable and email changes revoke sessions as described in guides 4–5. Never expose raw session IDs or hashes in UI.
- `SESSION_ENCRYPT=true`, HTTP-only, SameSite=Lax, host-only cookies (`SESSION_DOMAIN=null`) and `SESSION_SECURE_COOKIE=true` in production. Redis holds sessions/cache/queue in separate DBs; production must use TLS/private network and Redis auth as appropriate. Sessions/cache are not systems of record.
- 2FA secrets and recovery codes are encrypted casts on `User`; recovery codes are hashed. Raw recovery codes are flashed once only.
- Production forces HTTPS URL generation and secure cookies in `AppServiceProvider` (`$production`). If HTTPS is terminated by a reverse proxy, configure `TRUSTED_PROXIES` only for the actual proxy IP/CIDR so Laravel sees the correct scheme/client IP. Never trust `*` proxies.

### Authorization and input handling

- Authorize every resource against `request()->user()` and the stored `whmcs_customer_id` / local ownership. Numeric IDs in paths are untrusted selectors. Readers verify returned WHMCS client/user IDs where available and return null or throw `WhmcsApiException` on mismatch.
- Livewire public properties are user-controlled. Lock identifiers with `#[Locked]`, re-validate and re-authorize in every public action (see `ManageDnsRecords`), and keep pending destructive-action IDs server-side.
- Validate with Form Requests or component validation; normalize email/country/boolean input; use allowlists for statuses, cycles, departments, record types, TLDs and route tabs. Validate uploaded files by size, MIME and extension. Do not rely on client-side validation.
- CSRF is enabled for all state-changing web forms. `POST /hooks/whmcs` is intentionally outside the web group and is protected instead by HMAC signature + timestamp + strict payload validation + throttle. Never move it into the web group or disable CSRF elsewhere.
- Rate limiters in `AppServiceProvider`: login (5/min per email+IP), register (10/min IP), password reset (5/min), Google OAuth (20/min), 2FA challenge (5/min), WHMCS hook (120/min). Controllers also throttle billing/support/store/account mutations, payment initiation (`6/min`) and payment return/cancel/pending reads (`30/min`) individually. Preserve or tighten these when adding auth-adjacent actions.
- Passwords use `Password::defaults()`: production 12+ chars, mixed case, numbers, uncompromised; non-production 8+.

### Headers and CSP

`AddSecurityHeaders` runs globally and sets `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera/mic/geolocation off), `Cache-Control: private, no-store` for authenticated users, HSTS on HTTPS, and a nonce-based CSP for HTML when enabled. `AppServiceProvider` forces CSP + secure session in production. Guidelines for adding assets are in guide 13. Check CSP violations in a browser console before production rollout and verify Livewire navigation/forms and theme toggle still work.

`TrustHosts` is enabled by default from `APP_URL` and subdomains outside local/testing; set `APP_URL=https://my.oathost.com` correctly. `/up` is excluded from maintenance mode in `bootstrap/app.php` and deliberately bypasses session middleware (see `HealthController`) so monitoring still works if Redis is down; it reports 503 when PostgreSQL/Redis health checks fail.

### Error handling and logging

- Controllers/readers catch `Throwable` at the UI boundary, log safe identifiers (user/resource IDs, exception class) and show generic unavailable/error states. Do not log request bodies, WHMCS payloads, tokens, raw exception messages containing secrets, email content/attachments or card/payment data. The WHMCS payment adapter API verifies HMAC signatures/timestamps and logs only exception classes; initiation errors show generic messages and log only user/invoice IDs plus exception class. Return/cancel/pending pages and `PaymentBridge` never mark invoices paid from browser input.
- The WHMCS payment adapter and hook packages are installed separately in WHMCS. Keep their shared secrets and WHMCS API credentials out of this repository, use HTTPS for public endpoints, and never enable local HTTP overrides in production. Restrict signed `api.php` to the portal's server IP where possible.
- WHMCS event rows store only event metadata and sanitized error class. `failed_jobs` and Laravel logs may contain stack traces; restrict log access, rotate logs and avoid temporary debug dumps in production.
- Never return WHMCS API errors verbatim to customers. When debugging, use request/correlation IDs and safe metadata; use `APP_DEBUG=false` in production.

### Dependency and production safeguards

`AppServiceProvider` enables `Model::shouldBeStrict()` outside production and `DB::prohibitDestructiveCommands(true)` in production. Migrations must be forward-only after deployment; use `migrate --force` only during planned deployment. Review `composer audit` before release and keep Laravel/Livewire/Socialite/2FA packages patched. No real WHMCS/fake driver exists: tests must fake HTTP transports, not production integrations.

## Testing

### Environment and commands

Tests require PostgreSQL and Redis. PHPUnit config uses `APP_ENV=testing`, PostgreSQL database `oathost_portal_test` (the base test case refuses databases not ending in `_test`), Redis logical DBs 13/14/15 and prefix `oathost_test_`, array cache/session, sync queue and array mailer. Do not point tests at production or a shared real database.

```sh
composer test                 # clears config, runs php artisan test
php artisan test --filter=...
vendor/bin/pint               # style
PATH=/home/wanju/.local/node/bin:$PATH npm run build
```

Current suite after the WHMCS-replacement work: 155 tests / 1134 assertions passing, Pint clean, Vite build passing. Treat these numbers as a snapshot, not a target; add tests for every behavior change.

### Test layout and fakes

`tests/Feature/` contains authentication, Google, 2FA, password reset, account details/security/settings, dashboard, email verification/provisioning, hosting/domain, store, invoice/billing, payments/support, payment initiation/adapter/return flows and the bundled bank-transfer adapter, notifications, design-system, health, WHMCS API/dashboard/hook integration tests. `tests/Unit/` contains focused units (for example phone normalization).

WHMCS tests bind a fake HTTP transport/client via `tests/Support/FakesWhmcsHttp.php` (and helper fakes) so no live API calls occur. Google Socialite and mail are faked in tests. Follow existing patterns rather than mocking controllers or hitting the network.

### What to cover for a change

- Happy path plus validation errors, unauthorized/foreign IDs (404/403), unauthenticated/unverified/unprovisioned redirects and throttling where relevant.
- Remote integration failures (timeout, malformed response, mismatched customer ID, empty data) and resulting generic UI state/logging without leaked data.
- For Livewire: use `Livewire::test(...)`, assert locked state cannot be tampered with through action inputs, provider failures and ownership rechecks.
- For webhooks/jobs: valid HMAC, bad signature/timestamp, payload allowlist, duplicate event IDs, queue dispatch failure, retries/failed status and notification deduplication. For the payment adapter: pay-page initiation forms, server-derived initiation fields and active-gateway checks, redirect/await-customer handoff, bundled bank-transfer instruction fallback/truncation and callback rejection, escaped pending instructions, generic failure handling, signed initiate/status requests, invalid endpoints/responses, non-mutating return/cancel/pending ownership checks, WHMCS authority over gateway completion claims, callback validation before recording and idempotent skipping for paid invoices.
- For schema: migration round-trip on a disposable test DB, model relationships/casts, factory states.
- For UI: component rendering/active nav/accessibility attributes, theme behavior, form errors and data-section states.

### Adding a feature: minimal checklist

1. Confirm whether data belongs to Laravel or WHMCS. If WHMCS, add a typed integration method/reader and DTO/mapper; never query its DB.
2. Add route in the correct middleware group with name, numeric/UUID constraints and throttle if sensitive.
3. Add FormRequest/Livewire validation and explicit ownership checks.
4. Keep controller/Livewire thin; place reusable logic in an `App\Services\<Module>` service/job.
5. Add Blade view/components following the UI guide; handle loading/empty/error states.
6. Add migration/model/factory if local persistence is truly required; update `docs/DATABASE.md`.
7. Add feature/unit/integration tests using fakes; run full suite + Pint.
8. Update relevant guide(s), `.env.example`/deployment docs for new config, and operational notes for jobs/schedules.

## Operations

- **Queue:** Redis queue requires a long-running worker (`php artisan queue:work redis --tries=5 --timeout=180`). Worker timeout must be below `REDIS_QUEUE_RETRY_AFTER` (default 240s). Run `php artisan queue:restart` after each deployment. Monitor `failed_jobs`, `whmcs_events.status`, `whmcs_sync_states`.
- **Scheduler:** one cron entry `* * * * * cd <app> && php artisan schedule:run` as the app user. Schedules include queue pruning, optional reconciliation, pending WHMCS event redispatch and processed-event retention pruning (`routes/console.php`). Use `onOneServer`/unique jobs as already configured; do not run duplicate schedulers without shared cache locks.
- **Health and logs:** monitor `GET https://my.oathost.com/up` (200 healthy, 503 if DB/Redis checks fail), authenticated pages, queue backlog and structured logs. `LOG_STACK=json`/`LOG_LEVEL=info` in production; do not enable debug.
- **Backups:** PostgreSQL backups are mandatory because identity, preferences, notification state and sync metadata are local. Also back up `APP_KEY` and `.env` securely offline; without the app key, encrypted columns/2FA secrets cannot be decrypted. Redis holds disposable cache and sessions but persistent queue data should survive restarts. WHMCS backups remain separately owned by the WHMCS deployment.
- **Deployment security:** see guide 15. Public docroot is `<app>/public` only; `.env`, logs, storage and source are never web-accessible. Use least-privilege system users and restrict CyberPanel/SSH access.

## Explicit non-goals / pitfalls

- Do not recreate a fake WHMCS driver or fake data for demos; use test HTTP fakes only.
- Do not add a second payment processor, store card data, or “mark paid” locally.
- Do not copy WHMCS customers/orders/services into portal tables as an authoritative store. Cached/read-model data must be disposable and rebuildable.
- Do not bypass `WhmcsApiContract`, throttling, signed URLs or approval checks for convenience.
- Do not touch the separate Next.js public website; this repository is independent.
