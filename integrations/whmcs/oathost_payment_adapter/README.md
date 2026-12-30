# Oathost Payment Adapter for WHMCS

A WHMCS add-on package that mediates payment handoff between the Oathost customer portal and payment gateway modules installed in WHMCS. The portal invokes a signed JSON API; customers interact with the provider or WHMCS as decided by the installed gateway adapter; provider callbacks go directly to this package in WHMCS.

This package includes adapters for WHMCS's built-in `banktransfer` gateway, Paystack's `paystack` gateway and the Oathost `mpesa` gateway (Safaricom Daraja STK Push). The Paystack adapter uses Paystack-hosted checkout, the M-Pesa adapter sends STK Push prompts and verifies Daraja callbacks, and both record transactions through WHMCS `localAPI`. All gateway credentials, transaction recording and invoice state remain in WHMCS; the portal never collects payment credentials or marks an invoice paid.

## Package layout

Install this directory as `/modules/addons/oathost_payment_adapter/` inside WHMCS:

- `oathost_payment_adapter.php` — WHMCS add-on metadata and configuration status screen.
- `bootstrap.php` — PSR-4 autoloader for `Oathost\WhmcsPaymentAdapter\`.
- `api.php` — signed server-to-server endpoint called by the Laravel portal.
- `callback.php` — public provider callback entry point; dispatches to `adapters/{gateway}.php`.
- `adapters/` — adapter registration files, including `banktransfer.php`, `paystack.php` and `mpesa.php`; see `adapters/README.md` for the extension contract.
- `src/` — shared protocol DTOs, signature checks, WHMCS environment and the authoritative `PaymentBridge`.
- `whmcs.json` — add-on manifest.

The M-Pesa adapter lazily creates and uses its own private `mod_oathost_mpesa_attempts` table for attempt tracking, callback matching and idempotency; it is separate from the custom gateway module's `mod_oathost_mpesa` table. Other operations use WHMCS `localAPI()` for invoice and payment-method reads and documented WHMCS APIs to record payments; the package does not directly query WHMCS core tables. The Laravel portal never stores provider credentials and never marks a WHMCS invoice paid.

## Configuration

Define these constants in WHMCS `configuration.php`. Do not commit values or place the secret in this package.

```php
define('OATHOST_PAYMENT_ADAPTER_SECRET', 'replace-with-a-long-random-shared-secret');
define('OATHOST_PAYMENT_CALLBACK_BASE_URL', 'https://billing.example.com');
define('OATHOST_PAYMENT_ALLOW_HTTP', false);
define('OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE', 300);
```

- `OATHOST_PAYMENT_ADAPTER_SECRET` — required shared HMAC secret. Use a long random value and configure the same value as `PAYMENT_ADAPTER_SECRET` in the portal.
- `OATHOST_PAYMENT_CALLBACK_BASE_URL` — optional public base URL for this WHMCS installation. When empty, the adapter falls back to WHMCS `SystemURL`/`$CONFIG['SystemURL']`. It must be HTTPS unless the local-only HTTP opt-in is enabled. A base URL with credentials, query string or fragment is rejected.
- `OATHOST_PAYMENT_ALLOW_HTTP` — must be the boolean `true` to allow an HTTP callback base. Use only for local development; never enable it in production.
- `OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE` — allowed clock skew in seconds for portal API requests. Accepted range is 30–900; default is 300.

The generated callback URL is:

```text
{callbackBase}/modules/addons/oathost_payment_adapter/callback.php?gateway={gateway}
```

Do not expose a development HTTP callback URL through a tunnel. Configure a public HTTPS base only after deployment.

### Portal side

Configure the portal `.env` with the matching adapter URL and secret:

```dotenv
PAYMENT_ADAPTER_URL=https://billing.example.com/modules/addons/oathost_payment_adapter/api.php
PAYMENT_ADAPTER_SECRET=replace-with-the-same-shared-secret
PAYMENT_ADAPTER_ALLOW_HTTP=false
PAYMENT_ADAPTER_CONNECT_TIMEOUT=5
PAYMENT_ADAPTER_TIMEOUT=15
PAYMENT_RETURN_PATH=/payments/return
PAYMENT_CANCEL_PATH=/payments/cancel
```

`PAYMENT_RETURN_PATH` and `PAYMENT_CANCEL_PATH` are the portal routes supplied to the adapter as return/cancel URLs. Gateway adapters should use them, or the portal's equivalent routes, when constructing provider return URLs. The portal refuses plain HTTP endpoints unless `PAYMENT_ADAPTER_ALLOW_HTTP=true` and the Laravel environment is `local` or `testing`.

### Included `banktransfer` adapter

`adapters/banktransfer.php` registers `src/Adapters/BankTransferAdapter.php` for the active WHMCS `banktransfer` module. It requires no provider credentials or public callback reachability:

- `initiate()` returns `pending` with `await_customer`, reference `banktransfer-{invoiceId}` and a 60-second refresh suggestion. If the WHMCS bank-transfer configuration contains non-empty `instructions`, they are included (sanitized and bounded) in the pending-page message; otherwise the adapter returns generic safe instructions with the invoice ID and payment reference.
- It never redirects to a provider. Manual payment confirmation still happens in WHMCS administration; the portal confirms the invoice only after WHMCS reports it paid.
- The adapter does not implement provider status queries, so `status` follows WHMCS invoice state and returns pending until confirmation.
- It rejects all callbacks: `banktransfer` has no signed provider callback protocol. A callback request for `banktransfer` returns HTTP 400 and cannot record a payment.

### Included `paystack` adapter

`adapters/paystack.php` registers `src/Adapters/PaystackAdapter.php` for the existing WHMCS `paystack` gateway module.

- Initiation uses the active WHMCS Paystack configuration (`testMode` and the corresponding secret key), resolves the WHMCS client's email with `GetClientsDetails`, and calls Paystack's `POST /transaction/initialize`. It returns a redirect to Paystack-hosted checkout. The signed initiation request may include an optional `channels` list (for example `["card"]`) from portal `PAYSTACK_CHANNELS`; when present it is sent to Paystack to restrict the hosted checkout channels. Provider keys are never sent to or stored in the portal.
- The payment reference is invoice-scoped and derived from the signed initiation idempotency key. It uses Paystack's documented alphanumeric/hyphen reference character set; signed webhook events with references from the existing WHMCS client-area module are acknowledged and ignored by this adapter.
- The add-on callback URL is supplied as Paystack's per-transaction `callback_url`. Browser GET returns are verified against Paystack's transaction verification API, then routed back to the portal return/cancel URL carried in verified transaction metadata.
- Webhook POST requests require a valid `X-Paystack-Signature` HMAC-SHA512 over the exact raw body. `charge.success` is verified again with Paystack before an invoice can be recorded. Other signed event types are acknowledged without recording.
- The adapter checks invoice ownership metadata, currency and requested amount against the current WHMCS invoice. It records with `AddInvoicePayment`, uses the Paystack reference as the WHMCS transaction ID, and checks for existing transaction IDs before recording. `PaymentBridge` independently checks ownership/outstanding status and skips invoices already paid.
- The optional status query verifies the Paystack reference but never records a payment. WHMCS invoice state remains authoritative.
- The adapter supports the currencies advertised by the installed Paystack module: NGN, USD, GHS, ZAR, EGP, KES, XOF and RWF. It converts the module's major-unit invoice amounts to Paystack subunits (multiply by 100); XOF/RWF fractions are rejected. See [Paystack supported currencies](https://paystack.com/docs/v2/api/supported-currencies).

#### Paystack setup and callback coexistence

Keep the existing WHMCS Paystack gateway module and its credentials in place. Configure the Paystack dashboard webhook to the Oathost callback URL so Paystack webhook events for portal payments reach the adapter:

```text
https://billing.example.com/modules/addons/oathost_payment_adapter/callback.php?gateway=paystack
```

The callback base must be public HTTPS for live use. The existing WHMCS client-area payment flow can continue to use `/modules/gateways/callback/paystack.php`; its browser callback still handles that flow. The Oathost receiver ignores signed webhook events whose reference is not one of its portal references, and acknowledges portal transactions already recorded by WHMCS rather than recording them twice. Confirm this coexistence in a sandbox before changing the Paystack dashboard webhook for a live account.

Provider-specific automated tests and live Paystack checkout/callback verification are pending. Do not enable the portal Paystack option for customers until those checks and the public callback configuration have been completed.

### Included `mpesa` adapter

`adapters/mpesa.php` registers `src/Adapters/MpesaAdapter.php` for the existing WHMCS `mpesa` gateway module (Oathost M-Pesa, Safaricom Daraja STK Push).

- Initiation requires a **KES** invoice and a WHMCS client whose country is `KE` or `Kenya`. The portal invoice page provides an editable M-Pesa phone field; the portal strips spaces, hyphens and parentheses and converts `07...`, `01...` or `7...`/`1...` to `254...` before validation. The signed initiation payload may include an optional `phone` (validated as `+?[0-9\s\-()]{7,40}` for direct API callers), which the adapter normalizes to Kenyan format (`07...`, `01...`, `+254...`, `254...` or `7...`) and uses for `PartyA`/`PhoneNumber`. If no portal phone is supplied, the adapter falls back to the WHMCS `GetClientsDetails` `phonenumber` for API compatibility. The callback amount/receipt checks still use the stored attempt; the phone itself does not affect invoice ownership.
- Configuration comes from the active WHMCS `mpesa` module (`getGatewayVariables('mpesa')`): `environment` (`sandbox` or `production`), `activechannel` (`till` or `paybill`), the selected channel's shortcode/passkey settings (`tillshortcode`, `tillstorenumber`, `tillpasskey` or `paybillshortcode`, `paybillpasskey`), `consumerkey`, `consumersecret` and `callbacktoken`. No provider credentials are stored in the portal.
- The STK Push amount is the WHMCS invoice balance (falling back to the invoice total if `GetInvoice` does not return `balance`), rounded up to whole KES. The callback amount is checked against the stored attempt amount; the rounded-up excess is expected to be handled by WHMCS as account credit.
- Attempts are recorded in the add-on-owned `mod_oathost_mpesa_attempts` table, created lazily on first use. A unique active-invoice guard prevents two active attempts for the same invoice while `initiating`, `pending`, `uncertain` or `processing`; `review`/`failed`/`paid` release the invoice for new attempts. The custom gateway module's `mod_oathost_mpesa` table is not used or modified.
- The Daraja callback URL sent with each STK request is the add-on callback URL with `&token={callbacktoken}`, where the token is the active M-Pesa module's `callbacktoken`. Callback POST requests must include the matching `token` query value. `callback.php?gateway=mpesa` remains reachable at the public HTTPS base configured for the add-on.
- Callback validation parses `Body.stkCallback`, retries the `CheckoutRequestID` attempt lookup 7 times at 300 ms, rejects malformed/non-`0` results, and compares `MpesaReceiptNumber` and `Amount` with the stored attempt. Receipt/amount mismatches or duplicate receipts move the attempt to `review` for administrator reconciliation. A late success callback is accepted from `pending` or `uncertain`.
- Successful callbacks are claimed atomically and recorded through WHMCS `AddInvoicePayment` with the M-Pesa receipt as `transid` and fees `0`. Recording is idempotent by receipt, existing WHMCS transaction and attempt status; already paid/processing/failed/review attempts are acknowledged without recording. The adapter responds with JSON `{"Result":"..."}` to match the custom module.
- The optional status query reads the attempt table for the owned invoice/client and returns `pending`/`failed`/`completed`; `PaymentBridge` still only reports `completed` after WHMCS shows the invoice paid. It does not mutate WHMCS or query Daraja.
- Daraja HTTP 429/“Too Many Requests” responses during token or STK Push requests are mapped to an HTTP 429 adapter error and a failed attempt instead of a generic 502. The portal reports a temporary rate-limit message and allows the customer to retry after a short wait.
- The existing custom module's browser callback at `/modules/gateways/callback/mpesa.php?token=...` remains separate and continues to handle its own client-area checkout. Do not point the custom module's callback to the add-on. Provider-specific M-Pesa automated tests and live sandbox/production callback verification are pending.

## Portal API protocol

`POST api.php` accepts `application/json` only, with a maximum body of 16,384 bytes. The portal sends:

```json
{
  "action": "initiate",
  "invoice_id": 4001,
  "client_id": 1001,
  "gateway": "demo_gateway",
  "return_url": "https://portal.example.com/payments/return/4001",
  "cancel_url": "https://portal.example.com/payments/cancel/4001",
  "idempotency_key": "invoice-4001-attempt-1",
  "channels": ["card"]
}
```

or:

```json
{
  "action": "status",
  "invoice_id": 4001,
  "client_id": 1001,
  "gateway": "demo_gateway",
  "reference": "provider-reference"
}
```

Authentication headers:

- `X-Oathost-Timestamp` — Unix time in seconds, integer text.
- `X-Oathost-Signature` — lowercase hex HMAC-SHA256 of `"{timestamp}\n{exact raw JSON body}"` using the shared secret.

A successful response is HTTP 200 with:

```json
{
  "result": "success",
  "data": {}
}
```

An error response is:

```json
{
  "result": "error",
  "message": "Safe error message."
}
```

Initiation `data` contains `reference`, `status`, `action`, and `message`. Status `data` contains `reference`, `status`, and `message`. Status values are `pending`, `completed`, `failed`, and `cancelled`. Action types are `redirect`, `await_customer`, and `none`; pending results must include `redirect` or `await_customer`, while terminal results must use `none`. `redirect` requires an HTTP(S) URL; `await_customer` may include `poll_after_seconds` from 1 to 300.

The API rejects non-POST methods, non-JSON content types, invalid signatures/timestamps, malformed payloads, unknown actions, unconfigured adapters and unsupported gateways. Errors are logged with the exception class only; never log request bodies, signatures, transaction IDs, customer data or gateway credentials. Restrict `api.php` at the web server to the portal's IP address where possible; it is server-to-server and does not require a WHMCS client session or CSRF token.

## Callback protocol

Providers call:

```text
GET|POST /modules/addons/oathost_payment_adapter/callback.php?gateway={gateway}
```

`callback.php` requires a valid gateway slug and a registered adapter and forwards the request method, query, normalized server headers, raw body, POST fields and client IP to the adapter's `validateCallback()`. Provider signature and payload verification is the adapter's responsibility.

An adapter returns `CallbackValidation::ignore()` for an event it acknowledges without a payment, or `CallbackValidation::record(...)` with invoice ID, optional client ID, transaction ID, amount and fees. The package then verifies invoice ownership in WHMCS before invoking `recordPayment()`. It skips recording when the WHMCS invoice is already paid and rejects missing, foreign or non-outstanding invoices. The adapter then supplies the provider-facing `CallbackResponse` through `callbackResponse()`.

Provider callbacks must not pass through Laravel. WHMCS remains the authority for whether an invoice is paid, and adapters must make recording idempotent by transaction ID.

## Implementing a gateway adapter

Add adapter files in `adapters/`, one per WHMCS payment gateway slug. Each file must return an object implementing `Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter`; optionally implement `StatusQueryAdapter` to answer status queries. See `adapters/README.md` for the contract and safety requirements.

`PAYSTACK_CHANNELS` in the portal `.env` accepts comma-separated values or a JSON array and is passed to the adapter only for the `paystack` gateway; leave it blank to use Paystack's default channels. Gateway configuration is read only for active WHMCS gateway modules via `GetPaymentMethods` and `getGatewayVariables()`. Do not read credentials directly from source files or Laravel configuration. For other online providers, do not add an adapter until the corresponding WHMCS module and test credentials are available.

## Payment authority rules

- An already-paid WHMCS invoice is returned as `completed` without contacting an adapter.
- An adapter claiming `completed` during initiation is downgraded to `pending` with an `await_customer` action until WHMCS reports the invoice paid.
- A status query claiming `completed` while WHMCS still shows the invoice unpaid is downgraded to `pending` with an awaiting-confirmation message.
- Cancelled WHMCS invoices report `cancelled`; refunded invoices report `failed` with a refund message.
- Callbacks are acknowledged without recording when WHMCS already shows the invoice paid.
- Invoice status and ownership are read from WHMCS on each operation; request input is never trusted as payment authority.

## Installation and verification

1. Copy this directory to WHMCS `/modules/addons/oathost_payment_adapter/`.
2. Configure the shared secret and public HTTPS callback base in WHMCS `configuration.php`.
3. Configure the matching portal environment values and clear/rebuild Laravel configuration.
4. Activate the add-on in WHMCS administration. The configuration screen reports only whether the secret and callback base are configured; it never prints secret values.
5. Activate/install WHMCS gateway adapters before enabling a payment gateway. The bundled `banktransfer` adapter is ready when the WHMCS Bank Transfer module is active; add its `instructions` setting in WHMCS if customer-specific bank details are required. The `paystack` adapter requires the existing WHMCS Paystack module, matching test/live credentials, and the Paystack dashboard webhook pointed to the public HTTPS Oathost callback URL. The `mpesa` adapter requires the existing custom `mpesa` module with valid Daraja credentials, selected channel settings, `callbacktoken`, KES invoices, and KE/Kenya clients; the invoice page collects an editable M-Pesa phone number and falls back to the WHMCS client phone only when no portal phone is supplied.
6. Configure the portal's authenticated return/cancel routes and verify that browser return pages read WHMCS status without changing it.

Automated tests cover the protocol DTOs, signature checks, URL policy, gateway registry, bundled bank-transfer adapter, `PaymentBridge` authority rules, portal adapter HTTP client and initiation/return/cancel flows using fakes. Provider-specific Paystack/M-Pesa tests and live provider checkout/callback verification remain pending. Development-environment verification covers add-on installation/activation, signed API requests against live WHMCS `localAPI`, and the portal `HttpPaymentAdapter` calling the live `banktransfer` initiation/status flow. The local development callback base uses HTTP and is not reachable by Paystack or Safaricom; live callback delivery requires a public HTTPS WHMCS base.
