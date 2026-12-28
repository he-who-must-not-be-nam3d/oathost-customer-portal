# 1. Login and registration

## What this area does

Provides email/password registration and sign-in, password reset, Google OAuth sign-in, remember-me, throttling, active-account enforcement and two-factor challenge entry. It does not authenticate against WHMCS. Portal identity is the `users` table; WHMCS customer provisioning is a later step.

## Routes and entry points

| Purpose | Route | Handler |
|---|---|---|
| Sign-in form | `GET /login` (`login`) | `Auth\AuthenticatedSessionController@create` |
| Sign-in submit | `POST /login` (`login.store`) | `Auth\AuthenticatedSessionController@store` |
| Registration form | `GET /register` (`register`) | `Auth\RegisteredUserController@create` |
| Registration submit | `POST /register` (`register.store`) | `Auth\RegisteredUserController@store` |
| Forgot password | `GET/POST /forgot-password` | `PasswordResetLinkController` |
| Reset password | `GET /reset-password/{token}`, `POST /reset-password` | `NewPasswordController` |
| Google redirect/callback | `/auth/google/redirect`, `/auth/google/callback` | `Auth\GoogleAuthController` |
| 2FA challenge | `/two-factor-challenge` | `Auth\TwoFactorChallengeController` |
| Sign out | `POST /logout` (`logout`) | `AuthenticatedSessionController@destroy` |

Guest-only routes use Laravel's `guest` middleware. Forms are Blade views under `resources/views/auth/` using the shared portal UI components. Validation lives in `app/Http/Requests/Auth/`.

## Registration flow

1. `RegisterRequest` trims names, lowercases/trims email, and validates `firstname`, `lastname`, unique lowercase email, and confirmed password using `Password::defaults()`.
2. `RegisteredUserController@store` creates a `User` with status `Active`, provisioning status `PendingDetails`, and the hashed password through the model cast. It fires Laravel's `Registered` event (verification email) and calls `LoginService::login`.
3. New users are redirected by `LoginService` according to state:
   - unverified email → `verification.notice`;
   - verified but incomplete details → `account.details.edit`;
   - verified/details complete but not provisioned → `account.setup`;
   - provisioned → intended URL or `dashboard`.
4. Password rules are centralized in `AppServiceProvider`: production requires 12+ characters, mixed case, numbers and `uncompromised()`; non-production requires 8+. Change password policy only in `AppServiceProvider`.

## Login flow

- `LoginRequest` normalizes email. `AuthenticatedSessionController@store` checks credentials with `Auth::validate`, loads the user, rejects missing/inactive accounts with the generic `auth.failed` message, then calls `LoginService`.
- `LoginService::login` checks `hasTwoFactorEnabled()`. Without 2FA it calls `completeLogin`, which performs `Auth::login` (including remember), regenerates the session, and applies the same redirect order as above.
- With 2FA it stores only `auth.two_factor_user_id` and `auth.two_factor_remember` in the session, regenerates the session and redirects to `two-factor.challenge`. No authenticated session exists until the challenge succeeds.
- `EnsureAccountActive` runs in the `web` middleware group and logs out accounts that become inactive. `TrackUserSession` records/validates `user_sessions` rows and can terminate revoked sessions; see guide 4.
- Logout deletes the current `UserSession` row, logs out, invalidates the session and regenerates the CSRF token.

## Password reset

- `PasswordResetLinkController@store` uses Laravel's password broker and always shows the same neutral response, so it does not disclose whether an email exists.
- `NewPasswordController@store` consumes the broker token. On success it updates the password hash, rotates `remember_token`, revokes all active `user_sessions` rows and fires `PasswordReset`. The user must sign in again.
- Reset emails use the configured Laravel mailer. If mail delivery fails, the neutral response is still shown; diagnose via logs/mail provider.

## Google OAuth

- `GoogleAuthController@redirect` refuses to start when `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET` are blank. Socialite requests `openid profile email`.
- Callback accepts only a non-empty Google ID and a valid, Google-verified email. It finds by `google_id`, then by lowercase email. Existing email-linked accounts can be linked only if they have no different Google ID; a new user is created with `password = null`, verified email and `PendingDetails`, then the `Registered` event fires.
- Inactive users are rejected. Existing users keep their existing verification timestamp. Link/sign-in then goes through `LoginService` (including 2FA when enabled).
- Google users have no portal password, so password-only checks in controllers are conditional on `$user->password !== null`. Preserve that pattern when adding sensitive actions.

## Throttles and error handling

Rate limiters are defined in `AppServiceProvider`:

- `login`: 5/min per normalized email + IP.
- `register`: 10/min per IP.
- `password-reset`: 5/min per email/request IP.
- `google`: 20/min per IP.
- `two-factor`: 5/min per pending user/session + IP.

Clear user-facing errors through validation errors and `withErrors`; never reveal WHMCS/API exception text.

## How to change authentication

- **Change fields or validation:** update the FormRequest and Blade form, then add migration/model/factory changes if stored. Keep email normalized to lowercase.
- **Change post-login destination:** edit `LoginService::completeLogin` and `User::setupDestinationRouteName()`; do not duplicate the redirect ladder in controllers. `EnsureAccountSetup` protects the same states.
- **Add a social provider:** add a Socialite controller that follows Google's verified-email rules, a config/services entry, routes under `guest` + throttle, and account-linking/conflict tests. Do not trust unverified provider email or auto-link to an existing account from an unverified address.
- **Add an auth screen:** create Blade view under `resources/views/auth`, route under `guest` where appropriate, FormRequest, controller, throttle and `tests/Feature/Auth/` coverage.

## Tests to update

Look in `tests/Feature/Auth/` (registration, login, reset, Google, email verification) and `tests/Feature/Security/`. At minimum cover happy path, validation failures, inactive users, throttling, redirect state order and session invalidation. Feature tests should not call real Google or real mail.
