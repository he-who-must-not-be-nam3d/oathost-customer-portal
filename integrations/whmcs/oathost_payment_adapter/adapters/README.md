# Payment gateway adapters

This directory is the provider extension point for the Oathost Payment Adapter. It includes the bundled `banktransfer.php` manual-payment adapter. Additional online-provider adapters are added per gateway once approved and supplied with test credentials.

## Included adapter: `banktransfer`

`adapters/banktransfer.php` registers `src/Adapters/BankTransferAdapter.php` for `banktransfer`. It returns `pending`/`await_customer` with deterministic reference `banktransfer-{invoiceId}` and a 60-second refresh suggestion. Configured `instructions` from the WHMCS Bank Transfer module are included when present; otherwise generic safe instructions with the invoice ID and reference are shown. It does not redirect, does not query provider status, and rejects callbacks with HTTP 400 because bank transfer has no provider callback protocol. Manual payment confirmation remains in WHMCS administration and the portal confirms only from WHMCS state.

## Registration

Place each adapter at `adapters/{gateway}.php`, where `gateway` is the lowercase WHMCS gateway module slug matching `^[a-z0-9][a-z0-9_]{0,63}$`. The file must be pure registration and return one object implementing:

```php
Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter
```

Optionally implement `Oathost\WhmcsPaymentAdapter\Contracts\StatusQueryAdapter` to answer portal status queries. `GatewayAdapterRegistry` loads a file only when that slug is requested; invalid slugs and missing files resolve to no adapter.

## Required adapter behavior

### `initiate(InitiationContext $context, array $configuration): InitiationResult`

- Use `$context` values: WHMCS invoice ID, client ID, gateway slug, amount, currency, invoice status, portal return/cancel URLs, generated WHMCS callback URL and idempotency key. Never trust an amount supplied by the browser.
- Use gateway credentials only from `$configuration`, which comes from the active WHMCS gateway module via `getGatewayVariables()`.
- Build a provider payment request and return an `InitiationResult`.
- A pending result must include `PaymentAction::redirect(...)` or `PaymentAction::awaitCustomer(...)`. A terminal result must use `PaymentAction::none()`.
- A `completed` result will be downgraded by `PaymentBridge` until WHMCS shows the invoice paid. Do not mark WHMCS paid from `initiate()`.

### `validateCallback(CallbackRequest $request, array $configuration): CallbackValidation`

- Verify the provider signature, timestamp, amount, currency and any provider-specific payment status before returning `CallbackValidation::record(...)`.
- Return `CallbackValidation::ignore()` for events that should be acknowledged without a payment.
- Do not write to WHMCS here. `PaymentBridge` checks invoice ownership and state after validation and before recording.
- Reject malformed, unsigned or failed callbacks by throwing `PaymentException::callbackRejected()` or a gateway failure. Never return a payment record for an unverified event.
- Treat `invoiceId` as untrusted input. The bridge resolves ownership using WHMCS `GetInvoice`; if the callback includes a client ID, it must match the invoice's WHMCS client ID.

### `recordPayment(CallbackValidation $payment, array $configuration): void`

- Record the validated payment in WHMCS using documented WHMCS APIs; never query or update WHMCS tables directly.
- The operation must be idempotent by provider transaction ID, including retries after a timeout or lost response.
- Verify the invoice, amount, currency and outstanding status again where the WHMCS API requires it. Do not overwrite a paid invoice or accept a mismatch.
- Apply provider fees through `$payment->fees`; use the validated transaction ID and amount.
- Exceptions propagate as safe gateway failures; never include credentials or raw provider payloads in messages or logs.

### `callbackResponse(CallbackValidation $payment): CallbackResponse`

Return the provider-required acknowledgement using `CallbackResponse::text(...)` or `CallbackResponse::json(...)`. Providers retry non-2xx responses, so keep acknowledgements accurate and idempotent.

### Optional `queryStatus(StatusQueryContext $context, array $configuration): StatusResult`

Query only the provider reference for the given invoice/client and return `pending`, `completed`, `failed` or `cancelled`. `PaymentBridge` still downgrades an unpaid WHMCS invoice to `pending` and derives terminal `cancelled`/`failed` states from WHMCS invoice status. Never use a status query to mutate WHMCS.

## Constraints

- One adapter per WHMCS gateway slug; no credentials, secrets or provider payloads committed in the adapter file.
- Keep adapter registration files provider-specific and small; shared implementation belongs under `src/`. The bundled adapter's display text is escaped by the portal, but still avoid embedding untrusted HTML in payment messages.
- Do not call Laravel or the portal from a provider callback.
- Use `UrlPolicy::isHttpUrl()`/the DTO constructors for URL and field validation; do not invent an inconsistent slug or action format.
- Keep network calls bounded with short timeouts; do not retry non-idempotent payment creation blindly.
- Add provider-specific tests with fixtures and fake WHMCS/provider responses before enabling a live gateway.
- Update the package README and portal integration documentation when a concrete adapter is implemented.
