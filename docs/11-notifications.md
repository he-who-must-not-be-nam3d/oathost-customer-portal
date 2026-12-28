# 11. Notifications

## What this area does

Provides an in-portal notification center, per-category portal/email preferences, unread badges, and an idempotent in-app notification sender used by account/security/provisioning and WHMCS event processing. Notifications are stored in Laravel's `notifications` table for each user; email delivery is optional and off by default.

## Components

- `App\Notifications\PortalAccountNotification` — database + optional mail notification with deterministic UUID derived from an event key. Stores `event`, `category`, `title`, `message` in the JSON data and exposes the category through the portal notification model for filtering.
- `App\Services\Notifications\PortalNotifier::send(User $user, string $event, string $title, string $message)` — creates/sends one notification per deterministic event key. If the same event key was already sent for that user it returns without duplicating; concurrent duplicate insert races are handled by checking the notification ID after a `QueryException`.
- `App\Services\Notifications\NotificationCenter` — category labels, preference lookup, visible-query filtering, unread count.
- `NotificationController` + views under `resources/views/notifications/` — list, mark one/all read, preference form.
- View composer in `AppServiceProvider` supplies `notificationUnreadCount` to sidebar/topbar/mobile nav.

## Categories and preferences

Categories are fixed in `NotificationCenter::CATEGORIES`: `account`, `hosting`, `domains`, `billing`, `payments`, `support`, `announcements`, `security`. Each user has `notification_preferences` JSON with `portal.<category>` and `email.<category>` booleans. Missing portal preferences default to true; missing email preferences default to false (`User::notificationPreference`).

`PORTAL_EMAIL_NOTIFICATIONS=true` must be set globally plus the user's email preference for a category; otherwise the notification is database-only. Email uses the Laravel mailer and links to `notifications.index`. Database notification storage happens before mail; mail exceptions after database persistence are logged and swallowed by `PortalNotifier` so delivery failures don't break the web request.

The category for a notification is derived in two places: stored `data.category` if present, otherwise the first segment before `.` of the event key (for example `security.password_changed` → `security`). Keep event keys prefixed with a valid category when sending. Live notifications use `PortalNotifier`; WHMCS events use `WhmcsEventCatalog::notification()` + `NotifyWhmcsAnnouncement`/event processor. Keep both consistent.

## Routes

| Route | Name | Handler |
|---|---|---|
| `GET /notifications` | `notifications.index` | `NotificationController@index` |
| `POST /notifications/{notification}/read` | `notifications.read` | `markRead` |
| `POST /notifications/read-all` | `notifications.read-all` | `markAllRead` |
| `GET /settings/notifications` | `notifications.preferences` | `editPreferences` |
| `PUT /settings/notifications` | `notifications.preferences.update` | `updatePreferences` |

All require the authenticated verified/provisioned portal group. Write actions have 10–20/min throttles.

## Reading and marking read

- `index` uses `NotificationCenter::visibleQuery($user)` (only categories currently enabled for the portal), paginates 25 newest first, attaches category labels/links per page and passes unread count.
- `markRead` looks up the UUID within the user's visible query (foreign or hidden IDs → 404) and sets `read_at` if unread.
- `markAllRead` updates unread rows in the visible query only. Hidden categories remain untouched.
- Link mapping in the controller sends hosting/domains/billing/payments/support/security to their index pages and defaults to dashboard.
- `editPreferences` receives all categories and current portal/email values; `updatePreferences` validates a required boolean for every `portal.*` and `email.*` category, then saves normalized arrays. Changing preferences changes what `visibleQuery` shows and thus unread counts.

## Sending a notification from application code

Use `PortalNotifier` with a stable event key:

```php
$notifier->send(
    $user,
    'account.contact_updated:'.$user->getKey(), // or a uuid suffix for a distinct non-idempotent event
    'Contact details updated',
    'Your contact details were updated in your WHMCS account.',
);
```

- Use a deterministic suffix when the action should be deduplicated (for example account verified/contact updated for a known event); use a UUID suffix (as 2FA/email/password controllers do) when each occurrence is a distinct event.
- Keep titles/messages free of secrets, tokens, raw API errors and unnecessary personal data.
- Do not call `$user->notify(new PortalAccountNotification(...))` directly unless you replicate its deterministic ID/category behavior; prefer the notifier service.

## How to extend

- **Add a category:** add it to `NotificationCenter::CATEGORIES`, map its default link in `NotificationController::linkForCategory`, ensure `User::notificationPreference` handles it, add tests for visibility/preferences and update any category allowlists in migrations/model if the DB enforces them. Note the notifications `category` column may have an existing constraint—inspect `docs/DATABASE.md`/migration before adding.
- **Add an event source:** map the WHMCS event in `WhmcsEventCatalog::notification()` with category/title/message, ensure the event handler in `WhmcsEventProcessor` invokes the notifier with a deterministic key, and test duplicate delivery.
- **Email templates/branding:** customize `PortalAccountNotification::toMail()` or publish a dedicated notification view; keep plaintext escaping and no sensitive data.
- **Announcements:** announcements from WHMCS use `catalog.announcement_updated`; see webhook guide and event catalog. Do not hard-code announcements.

## Tests

Look under `tests/Feature/Notifications/` and webhook tests. Cover idempotent duplicate sends, category filtering/unread count, mark read/all-read ownership/visibility, preference validation/defaults, email channel selection (`PORTAL_EMAIL_NOTIFICATIONS` + preference), mail-failure isolation, and category prefix handling.
