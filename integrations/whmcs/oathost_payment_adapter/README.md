# Oathost Payment Adapter for WHMCS

A WHMCS add-on package that mediates payment handoff between the Oathost customer portal and payment gateway modules installed in WHMCS. The portal invokes a signed JSON API; customers interact with the provider or WHMCS as decided by the installed gateway adapter; provider callbacks go directly to this package in WHMCS.

This package includes a provider adapter for WHMCS's built-in `banktransfer` gateway and an extension point for online providers. No online payment-provider adapter, redirect checkout or provider credentials are included yet. All payment processing, gateway credentials, transaction recording and invoice state remain in WHMCS.

## Package layout

Install this directory as `/modules/addons/oathost_payment_adapter/` inside WHMCS:

- `oathost_payment_adapter.php` — WHMCS add-on metadata and configuration status screen.
- `bootstrap.php` — PSR-4 autoloader for `Oathost\WhmcsPaymentAdapter\`.
- `api.php` — signed server-to-server endpoint called by the Laravel portal.
- `callback.php` — public provider callback entry point; dispatches to `adapters/{gateway}.php`.
- `adapters/` — adapter registration files, including `banktransfer.php`; see `adapters/README.md` for the extension contract.
- `src/` — shared protocol DTOs, signature checks, WHMCS environment and the authoritative `PaymentBridge`.
- `whmcs.json` — add-on manifest.

The package creates no database tables and does not query WHMCS tables directly. It uses WHMCS `localAPI()` for invoice and payment-method reads; adapters use documented WHMCS APIs to record payments. The Laravel portal never stores provider credentials and never marks a WHMCS invoice paid.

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
  "idempotency_key": "invoice-4001-attempt-1"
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

Gateway configuration is read only for active WHMCS gateway modules via `GetPaymentMethods` and `getGatewayVariables()`. Do not read credentials directly from source files or Laravel configuration. For online providers, do not add an adapter until the corresponding WHMCS module and test credentials are available.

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
5. Activate/install WHMCS gateway adapters before enabling a payment gateway. The bundled `banktransfer` adapter is ready when the WHMCS Bank Transfer module is active; add its `instructions` setting in WHMCS if customer-specific bank details are required.
6. Configure the portal's authenticated return/cancel routes and verify that browser return pages read WHMCS status without changing it.

Automated tests cover the protocol DTOs, signature checks, URL policy, gateway registry, bundled bank-transfer adapter, `PaymentBridge` authority rules, portal adapter HTTP client and initiation/return/cancel flows using fakes. Development-environment verification covers add-on installation/activation, signed API requests against live WHMCS `localAPI`, and the portal `HttpPaymentAdapter` calling the live `banktransfer` initiation/status flow. Live online-provider credentials, redirect checkout, public HTTPS callback delivery and provider callback signature validation remain unconfigured and unverified.
