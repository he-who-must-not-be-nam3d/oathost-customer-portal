# Portal implementation guides

These guides explain how each customer-facing area of the Oathost portal is implemented, how to change it safely, and how to add related features. Use them with:

- `ARCHITECTURE.md` — layers, request lifecycle, boundaries.
- `DATABASE.md` — tables, relationships, ownership rules.
- `INTEGRATIONS.md` — WHMCS API contract, webhook, sync and DNS adapter.
- `DEVELOPMENT.md` — local setup, commands, queues and security baseline.
- `IMPLEMENTATION_ROADMAP.md` and `MASTER_IMPLEMENTATION_PROMPT.md` — phase history and delivery rules.

## Guides

1. [Login and registration](1-login-register-page.md)
2. [Email verification, account setup and provisioning](2-email-verification-account-setup.md)
3. [Dashboard and navigation](3-dashboard-and-navigation.md)
4. [Account profile, contact details and security](4-account-profile-and-security.md)
5. [Two-factor authentication](5-two-factor-authentication.md)
6. [Hosting services](6-hosting-services.md)
7. [Domains, DNS and transfers](7-domains-dns-and-transfers.md)
8. [Store and order handoff](8-store-and-order-handoff.md)
9. [Invoices and payments](9-invoices-and-payments.md)
10. [Support tickets](10-support-tickets.md)
11. [Notifications](11-notifications.md)
12. [WHMCS webhook and reconciliation](12-whmcs-webhook-and-reconciliation.md)
13. [UI system, theme and components](13-ui-theme-and-components.md)
14. [Security, testing and operations](14-security-testing-and-operations.md)
15. [Deploying on a CyberPanel VPS](15-deploy-cyberpanel-vps.md)
16. [First deployment: WHMCS, customers, products and Google sign-in](16-first-deployment-whmcs-google-oauth.md)
17. [Payment gateway setup: WHMCS and the portal](17-payment-gateway-whmcs-portal-setup.md)

## Ground rules for changes

- WHMCS is authoritative for customers, services, domains, products, invoices, transactions and tickets. The portal stores identity, preferences, sessions, notification state, webhook events and sync metadata. Do not create a parallel billing/catalog database.
- Never read or write the WHMCS database directly. Use `WhmcsApiContract` and the typed readers in `app/Integrations/WHMCS`.
- Do not add payment-card collection or a parallel billing ledger. Payment provider credentials and payment confirmation stay in WHMCS. The portal uses the signed WHMCS payment adapter for handoff/status and links to WHMCS checkout/payment pages where available; it never marks invoices paid from a browser response.
- Keep state-changing actions CSRF-protected, authorized against `request()->user()`, validated server-side and throttled. A numeric ID in a URL is never proof of ownership.
- Any WHMCS call can fail or time out. Preserve the existing pattern: catch `Throwable`, log only safe identifiers/classes, show an unavailable/error state, and rethrow only where the caller handles it.
- New schema changes need a PostgreSQL migration, model/factory updates, database documentation and tests.
- Run `composer test` and `vendor/bin/pint` before considering a change complete. Node commands need `/home/wanju/.local/node/bin` on `PATH` in the current development environment.

## How the guides describe changes

Each guide lists the request path through routes → middleware/controller → services/readers → views, then gives concrete extension points. When adding a page, keep the same layering: route name, thin controller or Livewire component, validation/authorization, typed integration method, Blade view, feature tests, and documentation update.
