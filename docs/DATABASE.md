# Database

## Configuration

PostgreSQL via `DB_*` variables (`DB_SSLMODE`, `DB_CONNECT_TIMEOUT` included). Sessions run in UTC. Use `verify-full` SSL if the database is on another host. Tested with PostgreSQL 16.

Tests use `oathost_portal_test` and refuse to run against a database not ending in `_test`.

## Current tables

`users` (including portal preferences, WHMCS contact-email mirror, and pending verified-email change), `password_reset_tokens`, `notifications`, `whmcs_events`, `whmcs_sync_states`, `failed_jobs`, `job_batches`, `jobs` (Laravel default, unused while the queue is Redis), `migrations`.

`notifications` stores portal account/security events and their read state separately from WHMCS announcements. Notification IDs are deterministic per user and event key; `PortalNotifier` skips duplicates and handles concurrent-insert races. User notification delivery preferences and portal timezone/date/time preferences are stored as JSON on `users`. Dashboard data is cached in Redis, not in the database.

`whmcs_events` stores a minimal signed-hook event envelope with a unique event ID, event/resource identifiers, processing state, attempts and a sanitized error class; raw webhook bodies are not persisted. `whmcs_sync_states` records per-user/customer/resource sync status, attempt/success times, consecutive failures and a sanitized error class. Commercial records remain in WHMCS; these tables contain synchronization metadata only.

Notification category is indexed alongside `read_at` so portal visibility preferences and unread counts do not scan serialized notification payloads. Processed/ignored WHMCS event rows are pruned after the configured retention period; failed/pending events remain for recovery and operations review.

## Conventions

- Laravel naming: plural snake_case tables, `id` keys, `<singular>_id` foreign keys, alphabetical singular pivot names.
- Use `foreignId()->constrained()` with an explicit delete rule. PostgreSQL does not index foreign keys automatically, so add `index()` where they are queried.
- Use `timestampsTz()` / `timestampTz()`.
- External identifiers are named for their source (for example `whmcs_client_id`), indexed, and unique where the mapping is one-to-one.
- After a migration has been deployed, never edit it; add a new one. Provide `down()`.
- Do not leak query errors to users; let the exception handler log them.

## Ownership

**Laravel:** user accounts, account mappings, preferences, notifications, audit records, integration metadata, and temporary read models or caches.

**WHMCS only:** products, pricing, orders, services, domains, invoices, transactions, payment methods, tickets. A cached copy is disposable and never authoritative.

Never connect to the WHMCS database, and never reimplement WHMCS billing logic.
