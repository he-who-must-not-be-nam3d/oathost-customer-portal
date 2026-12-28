# 2. Email verification, account setup and provisioning

## What this area does

Verifies portal email ownership, collects the billing/contact fields required to create a WHMCS customer, queues provisioning, and shows setup progress until the local `User` has a valid `whmcs_customer_id`. It never creates a WHMCS customer synchronously in an HTTP request.

## Routes

| Route | Name | Access |
|---|---|---|
| `GET /email/verify` | `verification.notice` | authenticated, unverified |
| `GET /email/verify/{id}/{hash}` | `verification.verify` | authenticated + signed URL |
| `POST /email/verification-notification` | `verification.send` | authenticated, throttled 6/min |
| `GET /account/details` | `account.details.edit` | authenticated, verified |
| `PUT /account/details` | `account.details.update` | authenticated, verified |
| `GET /account/setup` | `account.setup` | authenticated, verified |
| `GET /account/setup/status` | `account.setup.status` | authenticated, JSON poll |
| `POST /account/provisioning/retry` | `account.provisioning.retry` | authenticated, throttled 6/min |

`EnsureAccountSetup` allows authenticated verified users to reach only the details/setup/status/retry/logout routes until `User::isProvisioned()` is true. Any other protected page redirects to the missing step. The `auth` + `verified` groups also apply.

## Verification flow

1. Registration (password or Google) fires `Registered`; password users receive Laravel's signed verification link. Google users arrive with a Google-verified email already marked verified.
2. `VerifyEmailController` requires the signed URL, the currently authenticated user matching `{id}`, and `hash_equals(sha1(email), hash)`. It marks email verified only once, fires `Verified`, sends an `account.verified` notification through `PortalNotifier`, then calls `ProvisioningManager::queueIfReady`.
3. The user is sent to `dashboard` if provisioned, otherwise `setupDestinationRouteName()`.
4. Resend uses `EmailVerificationNotificationController` with the `6,1` throttle.

## Account details and setup UI

- `AccountDetailsController@edit` rejects provisioned users. Users with complete details and no failed provisioning are sent to `account.setup`.
- `AccountDetailsRequest` validates company (optional), address lines, city, state, postcode, 2-letter country (uppercased) and phone. First/last name are retained on the user from registration.
- `AccountDetailsController@update` saves validated fields to `users` and calls `ProvisioningManager::queueIfReady`.
- The setup page shows polling state from `/account/setup/status`: `{provisioned: bool, failed: bool}`. Polling interval/timeout come from `config/portal.php` (`PORTAL_SETUP_POLL_INTERVAL_MS`, `PORTAL_SETUP_TIMEOUT_SECONDS`).
- A failed provisioning job is retried only through `ProvisioningManager::retry`, which requires complete details and no existing WHMCS ID.

## Provisioning state machine

Relevant columns on `users` (see `docs/DATABASE.md`):

- `whmcs_provisioning_status`: pending details → queued → provisioned/failed (see `App\Enums\ProvisioningStatus`).
- `whmcs_customer_id`: set only after WHMCS returns a matching customer ID.
- `whmcs_contact_email`: snapshot of the customer email used for WHMCS contact reconciliation.

`ProvisioningManager::queueIfReady` returns false unless email is verified, details are complete, user is not provisioned and `whmcs_customer_id` is null. It otherwise sets `Queued` and dispatches `App\Jobs\ProvisionWhmcsCustomer`.

The job calls the `CustomerProvisioner` contract, bound to `WhmcsCustomerProvisioner`. That integration creates a WHMCS client via `WhmcsApiContract`, checks the returned customer ID, updates the user to provisioned and records appropriate state/notifications. Because it is queued, Redis and a running worker are required for setup to finish. Failures are recorded as failed so the setup page can offer retry.

## How to change or extend

- **Add a required account field:** add migration + model fillable/casts + factory state, add validation in `AccountDetailsRequest`, add it to `WhmcsCustomerProvisioner`'s `AddClient` payload mapping, update setup/edit Blade views and WHMCS provisioning tests. Keep WHMCS as the source of truth after provisioning.
- **Change provisioning payload:** edit only `WhmcsCustomerProvisioner` and its DTO/contract tests. Do not call WHMCS from the controller.
- **Change progress UX:** edit `account.setup` view/JS and `AccountSetupController`; keep the JSON response shape or update both sides. The loader is intentionally a poll, not websockets.
- **Renew provisioning or recover failures:** use `ProvisioningManager::retry`/`ProvisioningRetryController`; avoid creating duplicate customers by enforcing the existing `whmcs_customer_id === null` guard and idempotency in the provisioner.
- **Change email-change verification:** that is a different flow in `AccountSettingsController` (guide 4), using `/settings/email/verify` and `pending_email`; do not reuse the initial verification endpoint.

## Failure behavior and tests

- Queue must run (`php artisan queue:work redis --tries=5 --timeout=180`) and Redis must be healthy, or users remain on setup.
- If WHMCS rejects/duplicates/returns a mismatched ID, keep the user unprovisioned and inspect logs/job failure. Never hand-edit a WHMCS ID without verifying it belongs to the same person.
- Tests: `tests/Feature/Auth/` verification tests, account setup/details feature tests, provisioning job tests, and `tests/Feature/Integrations/` WHMCS customer provisioner tests. Use HTTP fakes and queued-job assertions; no live WHMCS calls.
