# 10. Support tickets

## What this area does

Lists the customer's WHMCS support tickets, shows ticket threads, allows opening a ticket, replying with a small number of attachments, closing a ticket, and streaming attachments. WHMCS remains the ticket system; the portal only calls its API and enforces portal-side validation/throttling.

## Routes

| Route | Name | Handler | Throttle |
|---|---|---|---|
| `GET /support/tickets` | `support.tickets.index` | `SupportTicketController@index` | 30/min |
| `GET /support/tickets/create` | `support.tickets.create` | `SupportTicketController@create` | 30/min |
| `POST /support/tickets` | `support.tickets.store` | `SupportTicketController@store` | 6/min |
| `GET /support/tickets/{ticket}` | `support.tickets.show` | `SupportTicketController@show` | 30/min |
| `POST /support/tickets/{ticket}/replies` | `support.tickets.replies.store` | `SupportTicketController@reply` | 6/min |
| `POST /support/tickets/{ticket}/close` | `support.tickets.close` | `SupportTicketController@closeTicket` | 6/min |
| `GET /support/tickets/{ticket}/attachments/{reply}/{index}` | `support.tickets.attachments.show` | `SupportTicketController@attachment` | 30/min |

All are in the provisioned auth group; numeric parameters are constrained with `whereNumber`.

## Departments and eligibility

`WhmcsSupportReader::departments()` calls `GetSupportDepartments`. When `WHMCS_SUPPORT_DEPARTMENT_IDS` (`config('whmcs.support_department_ids')`) is populated, it filters to those IDs; when it is empty or unset, all departments returned by WHMCS are available. Use the env list as an optional restriction when internal departments should not be exposed.

Department IDs are always revalidated against the current department list (and the optional allowlist) on submit; client-provided department IDs cannot bypass it.

## Reading tickets

- `tickets($clientId, $limit = 50)` calls `GetTickets` with `clientid`; validates a returned client ID and each ticket owner where present; maps to `SupportTicket` DTOs. Failure on index sets `loadError` and an empty list.
- `ticket($clientId, $ticketId)` calls `GetTicket`, checks returned `userid`, maps `SupportTicketDetails`, verifies ticket ID and requires the detail's client ID to match. Null means not found/not owned. Controller failure renders `support.tickets.unavailable` 503; null → 404.
- The show view renders thread messages and attachment links plus a portal close-ticket form when the ticket is open. Closed tickets show a closed notice and hide reply/close controls; no WHMCS links are rendered.

## Opening a ticket

`create` loads available departments (or `loadError`) and accepts bounded `subject`/`message` query prefills (trimmed, max 200/20000 chars) from service/domain/support CTAs. `store` first re-fetches departments, validates, then calls the reader:

- `department_id`: required integer in the current available department IDs.
- `subject`: required 4–200 chars.
- `priority`: `Low`, `Medium`, or `High`.
- `message`: required 10–20000 chars.
- `attachments`: optional array, max 3. Each file max 2048 KB and MIME/extension allowlist: `pdf,jpg,jpeg,png,gif,txt,zip` (both `mimes` and `extensions` checked).

`WhmcsSupportReader::openTicket` revalidates the department, base64-encodes attachments for WHMCS's API (`attachments` array), calls `OpenTicket` and validates the returned positive ticket ID. API errors are logged safely and returned as a `ticket` form error with input preserved. Success redirects to the local ticket show page with a status message.

## Closing a ticket

`closeTicket` verifies ownership through `WhmcsSupportReader::closeTicket($clientId, $ticketId)`. The reader loads the ticket, returns idempotently if already `Closed`, otherwise calls `UpdateTicket` with `ticketid` and `status=Closed`. Foreign/missing tickets return a generic error/404 behavior; failures are logged safely and redirect with a generic message. Success redirects to the ticket show page with a status message.

## Replying and attachments

- `reply` validates `message` (2–20000 chars) and the same attachments rules, then calls `WhmcsSupportReader::reply($clientId, $ticketId, $message, $attachments)`.
- The reader first loads the ticket to verify ownership and rejects replies when status is `Closed`. It calls `AddTicketReply` with client/ticket/message and optional encoded attachments. Errors return a generic `reply` form error with input.
- `attachment` verifies ticket ownership, locates the attachment in the mapped reply (`replyId` + zero-based `index`), then calls `GetTicketAttachment` with `relatedid`, `type=reply`, `index`. It base64-decodes, rejects empty/oversized (>10 MB) data, derives filename safely and detects MIME with `finfo`. The controller streams it with `Content-Disposition` download and `nosniff`. Missing/foreign attachment → 404; API/decoding failure → 503.

Attachment upload limits need server configuration (see guide 15): `upload_max_filesize=2M`, `post_max_size=16M`, `max_file_uploads=3` are suggested to accommodate three 2 MB files plus multipart overhead. WHMCS enforces its own limits too.

## How to change or extend

- **Departments:** leave `WHMCS_SUPPORT_DEPARTMENT_IDS` blank to show all WHMCS departments, or set it to restrict the customer-facing IDs. Update tests and deployment env.
- **Add a ticket field/action:** extend DTOs/mapper + views. Any new mutation needs an explicit reader method with ownership check, validation and failure tests. Reopening tickets remains a support-ticket request unless an approved API workflow is implemented.
- **Change attachment policy:** update controller validation, WHMCS reader handling/tests, PHP upload limits, and docs together. Keep a count cap and size cap; do not trust file extensions alone.
- **Add notifications for customer replies:** webhook `ticket.customer_replied` may be processed/notified according to `WhmcsEventCatalog`; do not create duplicate ticket records locally.

## Security and performance

- Never pass a client-provided client ID. Every read/mutation is scoped to the authenticated user's `whmcs_customer_id`.
- Attachment access is only through an owned ticket + reply + index; do not proxy arbitrary WHMCS attachment URLs/IDs.
- Log only user/ticket/reply IDs and exception class. Do not log message bodies, attachment data, API secrets or raw WHMCS responses containing personal data.
- Ticket API calls are synchronous and subject to `WHMCS_CONNECT_TIMEOUT`/`WHMCS_TIMEOUT`; keep UI failure states and throttles.

## Tests

See `tests/Feature/Support/` and `tests/Feature/Integrations/WhmcsSupportReaderTest.php` (or equivalent). Cover optional department restriction, unrestricted default, validation boundaries, upload MIME/size/count rejection, ticket ownership/foreign null, closed-ticket reply rejection, API error messaging, attachment lookup/stream headers/oversize, and throttles.
