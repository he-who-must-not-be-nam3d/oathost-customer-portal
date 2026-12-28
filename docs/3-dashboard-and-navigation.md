# 3. Dashboard and navigation

## What this area does

Provides the authenticated shell: sidebar, top bar, mobile drawer, notification badge, page titles/breadcrumbs and the overview dashboard. Navigation is configuration-driven so routes, active states and icons stay consistent.

## Routes and access

- `GET /dashboard` → `DashboardController` (single-action controller).
- All portal pages sit inside `auth`, `verified` and `EnsureAccountSetup`. A user without a WHMCS customer ID is redirected back to setup rather than shown empty commercial data.
- `/` redirects visitors to `/login`; authenticated visitors proceed through the normal guest-login redirect. `/test-livewire` is a public diagnostic page that checks Livewire requests only; it does not call WHMCS. `/up` is the unauthenticated health endpoint.

## Layout composition

- Authenticated pages extend the portal layout under `resources/views/layouts/` and render `x-portal.sidebar`, `x-portal.topbar`, `x-portal.mobile-nav`, and `x-portal.theme-toggle` (top bar).
- `config/portal.php` holds brand name/host, navigation groups, route names, active route patterns, Material Symbols icon names and optional badge keys. `config/icons.php` is the icon-name allowlist.
- `AppServiceProvider` attaches a view composer to sidebar/topbar/mobile-nav. It supplies `notificationUnreadCount` from `NotificationCenter::unreadCount($user)`.
- Navigation resolves routes by name and compares the current route with `match` patterns (for example `hosting.*`). Only named routes that exist are listed. Icons are looked up from config, not arbitrary user strings.
- Active account state and session tracking middleware run for every web request; see guide 14.

## Dashboard content

`resources/views/dashboard.blade.php` hosts the class-based `App\Livewire\Dashboard\DashboardOverview` component (`resources/views/livewire/dashboard/dashboard-overview.blade.php`). The component reads a Redis-backed snapshot from `DashboardDataService`: customer summary, hosting services, domains, outstanding invoices, payments, open tickets and announcements. `DashboardSnapshot`/`DashboardSection` carry per-section `SectionStatus` (loading/ready/stale/empty/error) and `DashboardPresenter` formats them for display.

- On a cache miss, `DashboardDataService::forUser` dispatches a unique `RefreshDashboardSnapshot` job and returns a loading snapshot. The Livewire view polls while sections are loading/stale or provisioning is queued/in progress.
- Refresh uses a cache lock, updates sections through `WhmcsDashboardReader`, records per-resource/dashboard sync state in `whmcs_sync_states` via `WhmcsSyncTracker`, and stores only disposable snapshot data in Redis. WHMCS remains authoritative.
- `DashboardOverview::retryRefresh` forgets the user's cached snapshot so the next render queues a refresh. Because refresh is queued, Redis and a worker are required.

When adding dashboard cards, follow existing components (`resources/views/components/portal`, `components/ui`) and theme tokens. Add the new section to the snapshot/DTO mapping, `DashboardDataService` fetch/limit logic, presenter and view, then cover success, empty, stale, error and unprovisioned states in tests. Do not query the WHMCS database, read another customer's data, or display hard-coded/fake statistics.

## Adding or changing a navigation item

1. Confirm the target route exists in `routes/web.php` and its name.
2. Add an entry under the relevant group in `config/portal.php` with `label`, `route`, `match`, and an icon present in `config/icons.php`. Use `badge` only for a key the view composer supplies.
3. If the page should appear in a special state, keep matching patterns narrow so unrelated items are not active.
4. Add/extend the navigation rendering tests in `tests/Feature/` (design-system/navigation tests) and check desktop and mobile drawers.
5. Do not hard-code links in sidebar/topbar Blade templates unless the component is intentionally non-navigational.

## Changing layout or branding

- Brand accessible name defaults to `PORTAL_BRAND_NAME` in `config/portal.php`. The same transparent wordmark `public/images/oathost-logo-light.png` is used in both light and dark themes.
- `x-portal.brand` supports rectangular image logos through the `logo` prop; images preserve their aspect ratio and use `logo-alt` for accessibility. No host caption appears next to the logo.
- Appearance toggle: see guide 13. With no saved choice the portal follows the OS color scheme; the single icon button switches to and stores `light` or `dark`. The base layout pre-paint script prevents flash.
- Keep CSP compatibility: all script tags and Alpine/Livewire bootstrapping must work with the nonce-based policy. Do not add remote fonts/scripts/images without updating CSP and documenting it.
- Use existing Blade components (`x-ui.*`, `x-portal.*`) instead of duplicating markup/CSS. New icons belong in `config/icons.php`.

## Testing checklist

- Unprovisioned/unverified users are redirected correctly.
- Sidebar/topbar/mobile render configured links and active states.
- Theme toggle and prepaint behavior remain covered in `tests/Feature/DesignSystemComponentsTest.php`.
- Any new card/page has feature tests for its data boundary and failure mode.
