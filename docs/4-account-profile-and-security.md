# 4. Account profile, contact details and security

## What this area does

Lets an authenticated customer manage portal display settings, keep WHMCS contact details current, verify an email change, change password, view/revoke sessions, and reach 2FA management. Commercial contact data is updated through WHMCS `UpdateClient`, not in a parallel billing store.

## Routes

| Feature | Routes | Controller |
|---|---|---|
| Profile/preferences | `GET/PUT /settings/profile` (`account.profile*`) | `AccountSettingsController` |
| WHMCS contact update | `PUT /settings/contact` (`account.contact.update`, throttle 6/min) | `AccountSettingsController@updateContact` |
| Email change | `POST /settings/email`, `DELETE /settings/email`, signed `GET /settings/email/verify/{user}/{hash}` | `AccountSettingsController` |
| Account overview | `GET /account` (`account.show`) | `AccountController` |
| Password | `PUT /settings/password` (`account.password.update`) | `PasswordController` |
| Security page | `GET /settings/security` (`account.security`) | `SecurityController` |
| Sessions | `DELETE /settings/sessions/others`, `DELETE /settings/sessions/{userSession}` | `SessionController` |
| 2FA | `/settings/two-factor/*` | `TwoFactorController` (guide 5) |

All are behind the authenticated, verified, provisioned portal middleware group.

## Profile and display preferences

`AccountSettingsController@show` passes the user, `portalPreferences()` and allowed timezones; no WHMCS client-area link is rendered. `updateProfile` validates name, timezone, date format (`M j, Y`, `d M Y`, `Y-m-d`) and time format (`12h`/`24h`), then saves `name` and JSON `preferences`. Display helpers on `User` format dates/times using preferences. To add a preference, add validation + default + formatter/accessor + form field + tests; no migration is needed for keys inside `preferences`, but document the JSON shape.

## WHMCS contact details

`updateContact` is available only to provisioned users (`isProvisioned()` and positive `whmcs_customer_id`, otherwise 404). It normalizes/validates billing fields and requires `current_password` when the user has a local password.

It calls `WhmcsApiContract::callOrFail('UpdateClient', ['clientid' => $user->whmcs_customer_id, ...$contact])`, verifies any returned client/user ID matches, then updates the local copy and sends an `account.contact_updated` notification. On API failure it logs safe context and returns a form error while leaving local data unchanged.

To add a contact field: add validation in `updateContact`, include it in the `UpdateClient` payload, add the users column/migration + factory and form, and test payload/response mismatch and failure. Never trust a client ID from the form.

## Email address change

1. `requestEmailChange` lowercases/validates `new_email` (must differ and be unique against both `email` and `pending_email`), requires current password when present, stores `pending_email`, and emails a signed, one-hour URL to the **new** address using `VerifyPortalEmailChange`.
2. `verifyEmailChange` validates the signature and hash, checks for a conflicting account (409), and—if provisioned—updates WHMCS first with `UpdateClient`. Only after WHMCS succeeds does it replace local `email`, sync `whmcs_contact_email`, clear pending state and mark verified.
3. It revokes all other sessions; the current session is refreshed if the same user is signed in. Otherwise the user is sent to login. A `security.email_changed` notification is stored.
4. `cancelEmailChange` clears `pending_email` (requiring current password when present).

Invariant: WHMCS email and portal sign-in email are not intentionally left divergent after a successful verification. If WHMCS fails, local email stays unchanged. Mail failure returns an error; check the configured mailer and logs. Tests live under `tests/Feature/Account` and security/email-change suites.

## Password and sessions

- `PasswordController@update` uses `UpdatePasswordRequest` (current-password confirmation is required in that request) and `Password::defaults()`. It saves the new hash, revokes all sessions except the current hash when a session exists, and sends a `security.password_changed` notification. Passwordless Google accounts should set a password through the dedicated flow rather than bypassing current-password policy.
- `TrackUserSession` (web middleware) hashes the session ID, creates a `user_sessions` row on first authenticated request, rejects revoked/mismatched rows by logging out and invalidating the session, and updates last activity/IP/user agent. Session hashes are derived values, never raw IDs.
- `SecurityController@show` lists non-revoked sessions and 2FA setup state (QR data URI when a secret exists but is unconfirmed, remaining recovery codes).
- `SessionController@destroyOthers` revokes all others; `destroy` only revokes a session owned by the current user, returns 404 for someone else's row, and refuses to revoke the current session via that endpoint. All actions redirect to `account.security`.

When adding a security-sensitive action, require current password if the account has one, revoke sessions where credential exposure is possible, notify the user, and add audit-oriented tests. Never expose raw session IDs or secrets in responses after setup.

## Tests

Review `tests/Feature/Account/`, `tests/Feature/Security/` and `tests/Feature/Auth/`. Cover normalization, authorization (other user's IDs), current-password requirements, WHMCS success/failure/mismatch, session revocation and email-change signed-URL expiry/tampering.
