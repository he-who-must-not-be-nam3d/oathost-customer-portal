# 5. Two-factor authentication

## What this area does

Adds optional TOTP (authenticator app) two-factor authentication on top of portal login. It uses `pragmarx/google2fa` to verify six-digit codes (with window tolerance configured in `TwoFactorService`) and stores hashed recovery codes. WHMCS has no role in portal 2FA.

## Routes

| Action | Route | Handler |
|---|---|---|
| Start setup | `POST /settings/two-factor/enable` | `TwoFactorController@enable` |
| Confirm setup | `POST /settings/two-factor/confirm` | `TwoFactorController@confirm` |
| Disable | `DELETE /settings/two-factor` | `TwoFactorController@disable` |
| Regenerate recovery codes | `POST /settings/two-factor/recovery-codes` | `TwoFactorController@regenerateRecoveryCodes` |
| Challenge form | `GET /two-factor-challenge` (`two-factor.challenge`) | `TwoFactorChallengeController@create` |
| Challenge submit | `POST /two-factor-challenge` (`two-factor.challenge.store`) | `TwoFactorChallengeController@store` |

Settings routes require auth/verified/setup; challenge routes are `guest` and throttled `two-factor`.

## User columns and service

`users` stores `two_factor_secret`, `two_factor_recovery_codes` (JSON hashes), and `two_factor_confirmed_at`. `User::hasTwoFactorEnabled()` is true only when a secret and confirmed timestamp exist. Raw secrets and plain recovery codes are never stored.

`App\Services\Security\TwoFactorService` owns all cryptography/QR behavior: generating secrets, verifying TOTP codes, generating plain recovery codes, hashing them, counting remaining codes, and producing the QR data URI (`qrCodeDataUri($user, $secret)`). If you change algorithm, hashing or code format, update this service only and its unit tests.

## Enabling

1. `enable` only works when 2FA is not already confirmed. It generates a new secret, clears recovery codes/confirmation, and redirects to `account.security`.
2. `SecurityController@show` detects an unconfirmed secret and passes a QR data URI to the security view. The user adds the account to their authenticator and submits a current code.
3. `ConfirmTwoFactorRequest` validates the code. `confirm` verifies it with `TwoFactorService`, generates plain recovery codes, saves only their hashes plus `two_factor_confirmed_at = now()`, and sends a `security.two_factor_enabled:<uuid>` notification.
4. Plain recovery codes are flashed once to the session (`with('recovery_codes', ...)`) so the view can display them after redirect. They are not recoverable later; users must regenerate if lost.

Setup is not active until confirmation. An abandoned setup can be restarted by calling `enable` again (it replaces the unconfirmed secret).

## Login challenge

- After a correct password (or Google sign-in), `LoginService::login` checks `hasTwoFactorEnabled()`. If enabled, it stores `auth.two_factor_user_id` and `auth.two_factor_remember` in the session, regenerates the session and redirects to `two-factor.challenge`. The user is not logged in yet.
- `create` redirects to login if no pending user ID exists.
- `store` reloads the user and requires active + 2FA enabled, otherwise clears pending keys and returns to login. It accepts either `code` (TOTP verified against the stored secret) or `recovery_code` (consumed via `TwoFactorService::consumeRecoveryCode`).
- A recovery code is removed from the stored hashes on successful use. Invalid attempts produce a validation error and remain subject to the throttle.
- On success it clears pending keys and calls `LoginService::completeLogin`, which applies verified/setup/provisioned redirects. Remember-me preference is carried through the pending session flag.

## Disabling and recovery codes

- `disable` and `regenerateRecoveryCodes` require the current portal password whenever the user has a local password. Passwordless Google users are exempt from the password check but still must be authenticated.
- `disable` clears secret, codes and confirmation, revokes every other active session, and sends a notification. The current session stays signed in.
- Regeneration is allowed only when confirmed 2FA is enabled; it replaces all old hashes and flashes the new plain codes once.

## How to change or extend

- **Require 2FA for sensitive actions:** introduce middleware or a confirmation step that checks the authenticated session was recently 2FA-verified; do not add per-controller ad hoc checks. Add tests with 2FA-enabled and passwordless users.
- **Change recovery-code count/format:** update `TwoFactorService` constants/hash method and tests; the UI reads the flashed array generically.
- **Add WebAuthn/passkeys:** implement as a separate factor with its own credentials table, enrollment routes, login challenge and recovery policy. Do not overload `two_factor_secret`.
- **Email/notification behavior:** keep notifications free of secrets or codes. Only titles/messages currently stored are safe.

## Tests

See `tests/Feature/Auth/TwoFactor*`, `tests/Feature/Security/` and unit tests for `TwoFactorService`. Cover pending-session requirements, expired/invalid code, recovery code single use, throttle, confirm-before-active, password requirement on disable/regenerate, session revocation, and the login redirect states after challenge.
