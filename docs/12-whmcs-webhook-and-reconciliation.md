# 12. WHMCS webhook and reconciliation

## What this area does

Receives small signed event notifications from WHMCS, processes them asynchronously to update portal read models/notifications and trigger catalog invalidation, and runs bounded, opt-in reconciliation jobs for provisioned customers. WHMCS remains authoritative; the portal does not modify WHMCS business data through the webhook. Provider payment callbacks use the separate WHMCS payment adapter described in `9-invoices-and-payments.md` and the package README, not this endpoint; Laravel never receives provider callbacks.

## Endpoint and security

`POST /hooks/whmcs` (`hooks.whmcs`) is declared outside the `web` group in `bootstrap/app.php` (no session/CSRF) with only the `throttle:whmcs-hook` limiter (120/min per IP). It is handled by `WhmcsWebhookController`.

The controller enforces:

- `WHMCS_HOOK_SECRET` configured, otherwise 503.
- JSON `Content-Type`, non-empty body, max 8192 bytes (413 otherwise).
- Headers `X-Oathost-Timestamp` (Unix seconds, integer) and `X-Oathost-Signature` (64 lowercase hex chars). Timestamp must be within `WHMCS_HOOK_TIME_TOLERANCE_SECONDS` (default 300, minimum 30).
- Signature: `hash_hmac('sha256', timestamp . "\n" . rawBody, secret)` compared with `hash_equals`.
- JSON object with only these keys: `event_id`, `event`, `client_id`, `resource_type`, `resource_id`, `event_ref`, `occurred_at`.
- `event_id` must be 64 lowercase hex; `event` must exist in `WhmcsEventCatalog`; `resource_type` must equal the catalog mapping; `resource_id` non-empty DNS-safe/ID-safe and numeric for client-owned resource types; TLD IDs have domain-label format.
- `event_ref` optional DNS-safe string ≤191; `occurred_at` optional parseable timestamp (defaults now).
- Global catalog events (`catalog.product_updated`, `catalog.tld_pricing_updated`, `catalog.announcement_updated`) must have null/absent `client_id`; other events need a positive numeric client ID. `client.updated` resource ID must equal the client ID.

Invalid requests return 400/401/413/415/422/503 as appropriate without revealing whether an event exists.

## Idempotency and queueing

Events are inserted into portal `whmcs_events` (`event_id` primary key) with `insertOrIgnore`, status `pending`, attempts 0 and `queued_at`. Duplicate already processed/ignored events return `202 {accepted:true, duplicate:true}`. Duplicates still pending/failed are re-queued by updating `queued_at`.

`ProcessWhmcsEvent` is dispatched after commit. It is a unique queued job (`ShouldBeUnique`, unique ID by event ID, 5 tries, 60s timeout, backoff 15/60/180/600s). If dispatch itself fails, the row is marked unqueued and the endpoint returns 503 so WHMCS can retry with the same event ID. `failed()` marks the row `failed`, stores only the exception class in `last_error` and logs safe context.

`DispatchPendingWhmcsEvents` re-dispatches pending events not queued within `WHMCS_PENDING_EVENT_RETRY_MINUTES`, scheduled every 10 minutes when `WHMCS_HOOK_SECRET` is set. Processed/ignored events are pruned weekly after `WHMCS_HOOK_EVENT_RETENTION_DAYS` (min 30, default 90). Failed rows remain for investigation.

## Event processing

`App\Services\WHMCS\WhmcsEventProcessor` handles an event ID, sets status/attempts/processed timestamp and invokes the appropriate action. `WhmcsEventCatalog` is the allowlist for event names, resource type mapping and notification content. Current events cover client contact updates, service lifecycle, domain renewal/transfer, invoice/transaction events, order events (including accepting owned pending orders via `AcceptOrder` on `order.paid`), tickets, catalog updates and announcements.

Typical effects:

- update local contact snapshot/sync state where applicable;
- send notifications for events listed in `WhmcsEventCatalog::notification()` (for example service/domain/invoice/ticket status) using deterministic event keys;
- invalidate store catalog cache (`WhmcsStoreReader::forgetCatalog()`) for catalog events;
- notify announcement updates (`NotifyWhmcsAnnouncement`) for announcements.

Unknown/unsupported events are rejected by the endpoint, not silently inserted. If you add an event to the catalog, add its processor handling and tests in the same change.

## Installing the WHMCS hook

`integrations/whmcs/oathost-portal-hook.php` is the companion hook file. In WHMCS:

1. Define `OATHOST_PORTAL_HOOK_URL` (for example `https://my.oathost.com/hooks/whmcs`) and matching `OATHOST_PORTAL_HOOK_SECRET` in `configuration.php` (never commit secrets).
2. Copy the hook file to WHMCS `/includes/hooks/` (for example `oathost_portal.php`). The file guards direct access and refuses to send without both constants.
3. HTTPS is required. `OATHOST_PORTAL_HOOK_ALLOW_HTTP=true` exists only for local development.
4. The hook derives event IDs from event/resource data + time bucket using the secret and sends minimal metadata only: event, client ID, resource type/id, reference, timestamp. It does not send customer names, emails, ticket bodies or amounts. It retries once with short timeouts. Delivery failures are logged via WHMCS `logActivity`, so monitor WHMCS activity logs.
5. Generate a long random shared secret, set the same value on both sides, rotate by coordinating both configs. A mismatch produces 401s at the portal.

## Reconciliation

When `WHMCS_SYNC_ENABLED=true`, `routes/console.php` schedules `DispatchWhmcsReconciliation` hourly with `withoutOverlapping(55)` and `onOneServer()`. It selects up to `WHMCS_SYNC_RECONCILE_BATCH_SIZE` provisioned users lacking a non-failed dashboard sync attempt within `WHMCS_SYNC_RECONCILE_INTERVAL_HOURS` (default 24), marks sync attempt state through `WhmcsSyncTracker` and dispatches `SynchronizeWhmcsCustomer` jobs. Those jobs pull current WHMCS data into portal sync snapshots/caches as implemented in `app/Services/WHMCS` and jobs; they do not mutate WHMCS. Sync state is visible in `whmcs_sync_states` for operational monitoring.

Keep sync off until Redis, queue workers and scheduler are healthy and WHMCS credentials are verified. Bounded batches prevent API storms; monitor logs, `failed_jobs`, `whmcs_events.status` and `whmcs_sync_states`.

## Scheduler and queue operation

`routes/console.php` schedules:

- `queue:prune-failed --hours=336` daily and `queue:prune-batches --hours=48` daily;
- reconciliation hourly when sync enabled;
- pending event dispatch every 10 minutes when hook secret is set;
- processed/ignored event pruning weekly when hook secret is set.

Requires cron `* * * * * cd <app> && php artisan schedule:run` and an always-on `queue:work redis --tries=5 --timeout=180` worker. Worker timeout must remain below `REDIS_QUEUE_RETRY_AFTER` (240). Run `php artisan queue:restart` after deployments.

## How to add an event end-to-end

1. Add provider hook in `integrations/whmcs/oathost-portal-hook.php` sending only allowed metadata; update WHMCS installation copy.
2. Add event/resource mapping and optional notification to `WhmcsEventCatalog`.
3. Implement effect in the event processor/service with idempotent logic.
4. Add controller webhook validation tests (signature/timestamp/size/fields/global-client rules), processor tests (duplicate/retry), notification tests and hook documentation.
5. Confirm the processed-event retention and sync state behavior still make sense.

## Tests and operations

See webhook/event feature tests, `tests/Feature/Integrations/` and job tests. Use HTTP fakes for WHMCS API and computed HMAC signatures; never use production secrets. To investigate a failure, inspect `whmcs_events` status/attempts/queued_at (safe metadata), Laravel logs and WHMCS activity log; do not log event payloads or API responses containing personal data.
