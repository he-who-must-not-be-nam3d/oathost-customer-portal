# 9. Invoices and payments

## What this area does

Shows WHMCS invoices with filters/search/pagination, invoice details, downloadable PDF, payment options/handoff, payment history and a status refresh action. Invoices for new portal cart/checkout orders are created by WHMCS `AddOrder` and then appear in the same billing views. All financial records and payment confirmation stay in WHMCS. The portal reads WHMCS state, initiates handoffs through a signed WHMCS payment adapter, and redirects or awaits manual payment; it never accepts card details or marks invoices paid. The bundled `banktransfer` adapter supports manual confirmation; the Paystack adapter redirects to Paystack-hosted checkout and verifies callbacks before recording through WHMCS; the M-Pesa adapter sends Daraja STK Push prompts to the phone number entered on the invoice payment panel (defaulting to the account phone) and verifies callbacks before recording the M-Pesa receipt through WHMCS.

## Routes

| Route | Name | Handler |
|---|---|---|
| `GET /invoices` | `billing.invoices.index` | `InvoiceController@index` (15/min) |
| `GET /invoices/{invoice}` | `billing.invoices.show` | `InvoiceController@show` (30/min) |
| `GET /invoices/{invoice}/download` | `billing.invoices.download` | `InvoiceController@download` (10/min) |
| `GET /invoices/{invoice}/pay` | `billing.invoices.pay` | `InvoicePaymentController` (30/min) |
| `POST /invoices/{invoice}/pay` | `billing.invoices.pay.initiate` | `PaymentInitiationController` (6/min) |
| `GET /payments` | `payments.index` | `PaymentController@index` (30/min) |
| `POST /payments/refresh` | `payments.refresh` | `PaymentController@refresh` (10/min) |
| `GET /payments/return/{invoice}` | `payments.return` | `PaymentReturnController@returned` (30/min) |
| `GET /payments/cancel/{invoice}` | `payments.cancel` | `PaymentReturnController@cancelled` (30/min) |
| `GET /payments/pending/{invoice}` | `payments.pending` | `PaymentReturnController@pending` (30/min) |

Payment return/cancel paths are configurable through `PAYMENT_RETURN_PATH` and `PAYMENT_CANCEL_PATH` (see `config/payments.php`). All routes require a provisioned user in the auth/verified/setup group; invoice routes use numeric ID constraints, initiation uses `throttle:6,1`, and status pages use `throttle:30,1`.

## Invoice list and search

`WhmcsBillingReader` is the stable API for invoices:

- `invoicePage($clientId, $offset, $limit, $status)` calls `GetInvoices` scoped with `userid`, ordered newest ID first, and returns `InvoicePage` with rows + WHMCS `totalresults`. Status must be one of `Unpaid`, `Paid`, `Cancelled`, `Refunded`, `Overdue`, `Payment Pending`.
- `searchInvoices($clientId, $query, $status, $maxResults = 1000)` walks bounded WHMCS pages (max 100 rows/page, capped at 5000), matches local lowercase text against ID, number, status, dates and total, deduplicates by ID and returns `InvoiceSearchResult` with `total` (matched visible set) and `truncated` indicator. This avoids WHMCS not supporting arbitrary text search. Truncation must remain visible in the UI.
- `invoice($clientId, $invoiceId)` calls `GetInvoice`, rejects a mismatched response `userid`, verifies the returned invoice ID and returns `InvoiceDetails` or null. This is the ownership check for details/PDF/payment pages.

`InvoiceController@index` validates `status`, `q`, `page`; uses search when `q` is non-empty, otherwise paginated listing (25/page). It catches failures, logs user ID + exception class and renders an empty list with `loadError = true`. The `searchTruncated` flag comes from the reader.

## Invoice detail, PDF and pay handoff

- `show` loads `InvoiceDetails` using the reader. On API failure → `billing.invoices.unavailable` 503; null → 404. Views render invoice lines/status/totals and actions.
- `download` uses `WhmcsInvoicePdfReader::read($clientId, $invoiceId)` which validates ownership, retrieves the document from WHMCS and returns a DTO with bytes + safe filename. Responses are `application/pdf`, attachment, `Cache-Control: private, no-store, max-age=0` and `X-Content-Type-Options: nosniff`. Null → 404; failure → 503 unavailable view.
- `InvoicePaymentController` loads owned invoice details; if outstanding, it loads available methods via `WhmcsPaymentReader::methods()` (`GetPaymentMethods`). Method-loading failure sets `methodsError` without hiding the invoice. Each active method renders a CSRF-protected POST form to `billing.invoices.pay.initiate` with only the WHMCS module slug as `gateway`; when exactly one method is available, the pay page automatically submits that single form (with a visible button fallback). The pay view never renders a local card form or accepts payment credentials.
- `PaymentInitiationController` rechecks the provisioned user, validates the gateway slug, loads the owned invoice and rejects paid/non-outstanding invoices, then re-reads active methods so only a currently enabled WHMCS gateway can be submitted. It calls `PaymentAdapterContract::initiate()` with server-derived invoice/customer IDs, configured return/cancel URLs and a generated idempotency key. Client input cannot supply an invoice ID, customer ID, amount, return/cancel URL or idempotency key.
- A pending `redirect` result leaves the portal for the adapter-supplied HTTP(S) provider URL. A pending `await_customer` result redirects to `payments.pending`, where the latest session attempt shows the adapter's customer instructions, reference and optional suggested refresh interval. Terminal `completed` results redirect to the return page; failed/cancelled results redirect to the cancel page. None of these results marks the invoice paid.
- `PaymentAttemptStore` keeps the latest attempt per portal user and invoice in the server-side session for display only. Reads verify the portal user ID and bounds on reference/message fields. Attempt data is never treated as payment authority, and all status pages still read the current WHMCS invoice state.
- Initiation errors are logged with only user ID, invoice ID and exception class; customers receive generic validation/error messages and no adapter payloads, secrets or upstream HTTP details are exposed.

## Payments page

`PaymentController@index` loads three independent data sets, each with its own `*Error` flag so one failure does not blank everything:

1. Available payment methods (`WhmcsPaymentReader::methods`).
2. Outstanding invoices across `Unpaid`, `Overdue`, `Payment Pending` via `WhmcsDashboardReader::invoices($clientId, 100, $status)`, deduplicated by ID, sorted by due date and capped at 100.
3. Transaction history via `WhmcsPaymentReader::transactions($clientId)`: calls `GetTransactions` with `clientid`, validates every returned transaction's `userid` when present, filters relevant positive/refund amounts, sorts newest first and caps to 20 (reader limit max 100).

`refresh` is a POST/redirect that re-runs the page load; it does not contact a payment provider or mutate anything. It exists to clear the browser's stale view after returning from WHMCS. CSRF and throttle apply.

## Signed WHMCS payment adapter

For the production setup sequence and a field-by-field guide to `PAYMENT_ADAPTER_*`, `PAYMENT_RETURN_PATH`, `PAYMENT_CANCEL_PATH`, `WHMCS_CONNECT_TIMEOUT` and `WHMCS_TIMEOUT`, see [Payment gateway setup: WHMCS and the portal](17-payment-gateway-whmcs-portal-setup.md).

Phases 1–3 added the gateway-agnostic payment handoff boundary, connected it to the portal pay page and awaiting-payment flow, and bundled a manual `banktransfer` adapter. The Paystack and M-Pesa adapters are implemented in the WHMCS add-on; provider-focused automated tests, live test checkout and public HTTPS callback delivery remain pending.

**Portal side**

- `PaymentAdapterContract` is bound to `HttpPaymentAdapter` in `AppServiceProvider`. `HttpPaymentAdapter` sends signed JSON to `PAYMENT_ADAPTER_URL`; request/response DTOs in `app/Integrations/WHMCS/Payments` enforce the gateway slug, HTTP(S) URLs, references, statuses, action types and pending/terminal invariants.
- The adapter request uses timestamp + HMAC-SHA256 over `"{timestamp}\n{exact JSON body}"`. Portal configuration: `PAYMENT_ADAPTER_URL`, `PAYMENT_ADAPTER_SECRET`, `PAYMENT_ADAPTER_ALLOW_HTTP`, `PAYMENT_ADAPTER_CONNECT_TIMEOUT`, `PAYMENT_ADAPTER_TIMEOUT`. Plain HTTP is rejected unless `PAYMENT_ADAPTER_ALLOW_HTTP=true` in `local` or `testing`.
- `PaymentReturnController` loads the owned WHMCS invoice and renders `payments.return` for return, cancel and pending states. It shows current WHMCS status only: paid invoices show confirmation; unpaid return/cancel/pending pages show non-confirming messages, the session attempt reference when present, and payment options while outstanding. A WHMCS failure renders `billing.invoices.unavailable` with 503; foreign/missing invoices return 404. No invoice is changed on any status route, and the `status` adapter API is not required to display current invoice confirmation.
- `config/payments.php` contains adapter settings and return/cancel paths. `.env.example` lists placeholder keys only.

**WHMCS side**

- The add-on package lives at `integrations/whmcs/oathost_payment_adapter/` (install at `/modules/addons/oathost_payment_adapter/`). Its `README.md` documents installation, configuration and the exact protocol; `adapters/README.md` documents provider adapter requirements.
- `api.php` accepts only signed `POST` JSON (`initiate`/`status`) up to 16 KiB, with `X-Oathost-Timestamp` and `X-Oathost-Signature`. It dispatches through `PaymentBridge` without sessions/CSRF, and returns `{result:"success", data:...}` or a sanitized error.
- `callback.php` is the public provider callback entry point: `GET|POST .../callback.php?gateway={slug}`. It forwards the request to the gateway adapter's `validateCallback`; provider signature validation belongs to the adapter. Adapters never talk to Laravel directly.
- `PaymentBridge` enforces WHMCS authority: paid invoices short-circuit as `completed`; unpaid invoices downgrade gateway completion claims to `pending`; cancelled/refunded invoices derive terminal state from WHMCS; callback ownership and outstanding state are rechecked before `recordPayment`; already-paid callbacks are acknowledged without recording. Recording must be idempotent by transaction ID.
- Gateway adapters are files at `adapters/{gateway}.php` returning `GatewayAdapter` (optionally `StatusQueryAdapter`). Configuration comes from active WHMCS gateway modules via `GetPaymentMethods` + `getGatewayVariables`; provider secrets stay in WHMCS configuration, never in this repo.
- The bundled `adapters/mpesa.php` registers `src/Adapters/MpesaAdapter.php` and `src/Adapters/MpesaClient.php` for the custom WHMCS `mpesa` module. It requires KES invoices and KE/Kenya clients, accepts the editable invoice-panel phone as the optional initiation `phone` (falling back to WHMCS `phonenumber` when omitted), rounds the invoice balance up to whole KES, sends Daraja STK Push with the add-on callback URL plus `callbacktoken`, tracks attempts in the add-on-owned `mod_oathost_mpesa_attempts` table, validates callbacks with receipt/amount checks and records through WHMCS `AddInvoicePayment`. Status queries map the attempt table while WHMCS invoice state remains authoritative. Provider tests and live callback verification remain pending; keep the custom module's own callback for its client-area flow.
- The bundled `adapters/banktransfer.php` registers `src/Adapters/BankTransferAdapter.php`. For an active WHMCS `banktransfer` gateway it returns pending/`await_customer` with reference `banktransfer-{invoiceId}`, a 60-second refresh suggestion and either sanitized/bounded WHMCS `instructions` or generic safe instructions. It never redirects or mutates WHMCS; status follows WHMCS state, and callbacks are rejected with HTTP 400 because bank transfer has no provider callback protocol. Staff still confirm the payment in WHMCS.
- Shared secret and callback base are constants in WHMCS `configuration.php`: `OATHOST_PAYMENT_ADAPTER_SECRET`, optional `OATHOST_PAYMENT_CALLBACK_BASE_URL`, local-only `OATHOST_PAYMENT_ALLOW_HTTP`, and `OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE`. Callback URLs require HTTPS unless the local-only opt-in is true. The development verification environment uses an explicit local HTTP base with that opt-in; production still requires HTTPS and a public base, and no production callback URL or tunnel is configured. Add-on configuration screen reports configured/not configured only and never prints the secret.

## How to change or extend

- **Add invoice fields/actions:** map fields in `WhmcsResponseMapper::invoiceDetails` / DTOs, then update views. Use `WhmcsBillingReader` for ownership checks. Never accept a customer ID from request input.
- **Change filters/statuses:** update the allowlist consistently in `InvoiceController`, `WhmcsBillingReader`, DTO helpers and tests. WHMCS only accepts its own status strings.
- **Change search:** keep bounded pagination and expose `truncated`; do not increase limits into unbounded loops. Add tests with multiple API pages and non-matching rows.
- **Paystack adapter:** `integrations/whmcs/oathost_payment_adapter/adapters/paystack.php` registers `PaystackAdapter`. It initializes hosted checkout, optionally sends the portal `PAYSTACK_CHANNELS` list (for example `card`) to restrict checkout channels, verifies HMAC-SHA512 webhooks and the Paystack transaction API, checks invoice amount/currency/ownership, and records through WHMCS `AddInvoicePayment`. Configure the Paystack dashboard webhook to the add-on callback URL only after sandbox verification; keep provider keys in WHMCS. See the package README for the existing WHMCS callback coexistence notes.
- **M-Pesa adapter:** `integrations/whmcs/oathost_payment_adapter/adapters/mpesa.php` registers `MpesaAdapter`. It sends Daraja STK Push, validates and maps callbacks to owned attempts, checks receipt/amount/duplicate transaction IDs, records through WHMCS `AddInvoicePayment`, and answers status queries from its attempt table without marking WHMCS paid. Configure the existing custom `mpesa` module with Daraja credentials, active channel and `callbacktoken`; ensure the public HTTPS add-on callback is reachable by Safaricom. See the package README and payment setup guide for setup and coexistence with the custom module's `/modules/gateways/callback/mpesa.php`.
- **Add or extend a provider adapter:** `banktransfer`, `paystack` and `mpesa` are the bundled adapters; for another online gateway, implement `integrations/whmcs/oathost_payment_adapter/adapters/{gateway}.php` following the adapter README and add provider-specific tests. Gateway credentials stay in WHMCS; portal requests use signed server-to-server calls with WHMCS-authoritative status, idempotent recording and explicit confirmation. Never trust a client-provided amount/status or mark an invoice paid from a browser redirect. Do not collect card data or add a second processor in Laravel.
- **Add PDF variant:** extend `WhmcsInvoicePdfReader` and validate content type/filename from the response; stream with no-store headers.

## Failure and security behavior

- Every WHMCS call can throw `WhmcsApiException`/transport errors. Controllers catch and log safe context; user errors are generic. Do not expose invoice data from another customer even if a response is inconsistent—reader checks throw or return null.
- `BankTransferAdapter` only reads the active gateway's `instructions` value; it never reads or logs provider credentials. Control characters are removed, the message is bounded to the 500-byte protocol limit, HTML is escaped by Blade and callbacks are rejected. It cannot record or confirm a payment.
- `MpesaAdapter` keeps provider credentials in WHMCS configuration only, requires the module callback token on POST callbacks, verifies the callback receipt/amount against its own attempt record, retries attempt lookup for 7×300 ms, claims processing atomically and marks mismatches/duplicates for administrator review. It never trusts browser returns and never writes WHMCS core tables directly; it uses WHMCS `AddInvoicePayment`/`GetTransactions`/`GetInvoice` APIs and its own attempt table. Callback responses use JSON `{"Result":"..."}` and do not expose provider payloads or credentials.
- Search/detail/payment-return IDs are numeric route constraints; ownership still comes from the customer ID bound to the authenticated user.
- Never log invoice PDFs, transaction data, adapter signatures/secrets, provider payloads or credentials. Adapter API errors expose only safe messages; adapter logs record exception classes only. Return/cancel pages never mutate WHMCS and provider callbacks never pass through Laravel.
- The payment adapter fails closed when misconfigured, when the endpoint is not HTTPS (except the explicit local/testing opt-in), when the response shape is invalid, or when a gateway adapter rejects a callback. System tests use fakes; live installation/activation and provider credentials remain external verification steps.

## Tests

See `tests/Feature/InvoiceBillingPortalTest.php`, `PaymentsAndSupportPhaseTest.php`, `PaymentInitiationFlowTest.php`, `PaymentAdapterPhaseTest.php`, `PaymentReturnFlowTest.php` and `OathostPaymentAdapterPackageTest.php` (plus `tests/Support/FakesWhmcsHttp.php`, `FakeGatewayAdapter.php` and `FakeWhmcsPaymentEnvironment.php`). Coverage includes list/filter/search pagination + truncation, API failure states, foreign invoice 404/null, reader ownership mismatch, PDF headers/ownership/error, method failure independent of invoice, transaction filtering/ownership, refresh throttling, pay-page initiation forms, server-side ownership/idempotency/URL derivation, redirect and await-customer handoff, bundled bank-transfer instructions/fallback/truncation and callback rejection, pending/return/cancel non-confirming status views, escaped adapter messages, generic adapter failure handling, signed adapter requests/errors, WHMCS authority over gateway completion claims, callback validation-before-recording, idempotent skipping for paid invoices, registry slug/path checks and URL/signature policies.
