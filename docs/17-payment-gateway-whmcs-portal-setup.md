# 17. Payment gateway setup: WHMCS and the portal

This guide explains the portal-to-WHMCS payment adapter, where to configure each secret/URL, and how to verify the payment flow. WHMCS remains the authority for gateway credentials, transactions, invoice state and payment confirmation. The portal never collects card details or marks an invoice paid.

## Supported gateway status

The WHMCS add-on includes a **manual `banktransfer` adapter**, an implemented **Paystack hosted-checkout adapter** and an implemented **M-Pesa STK Push adapter** for the existing WHMCS `mpesa` module. Bank-transfer payments are confirmed by staff in WHMCS. Paystack transactions are verified and recorded in WHMCS by the add-on; M-Pesa sends Daraja STK Push prompts, validates signed callbacks and records payments by M-Pesa receipt in WHMCS. The portal shows paid only after WHMCS reports that status. Paystack/M-Pesa provider-focused automated tests and public callback verification remain pending, so do not enable those online options for customers until those checks are complete.

Activating another online gateway in WHMCS alone does not make it work through the portal's signed adapter. The portal currently lists active methods returned by WHMCS `GetPaymentMethods`; don't expose an unsupported gateway to portal customers until a matching `adapters/{gateway}.php` implementation is installed and verified. If WHMCS must keep another method active for its own Client Area, a portal-side gateway allowlist is needed before exposing that method in the portal.

## How the connections work

The portal makes two separate server-to-server connections:

1. **WHMCS External API:** Laravel calls `{WHMCS_URL}/includes/api.php` with `WHMCS_API_IDENTIFIER` and `WHMCS_API_SECRET` for customer, invoice, payment-method and order operations.
2. **Oathost Payment Adapter:** Laravel sends signed JSON to `PAYMENT_ADAPTER_URL` in the WHMCS add-on. `PAYMENT_ADAPTER_SECRET` is a dedicated HMAC secret shared by Laravel and the add-on. The add-on uses WHMCS `localAPI()` and active WHMCS gateway modules internally.

`PAYMENT_ADAPTER_SECRET`, `WHMCS_API_SECRET`, `WHMCS_HOOK_SECRET`, and gateway/provider credentials are four distinct values. Never put gateway/provider credentials in the portal `.env`.

## 1. Install and configure the WHMCS add-on

1. Copy `integrations/whmcs/oathost_payment_adapter/` from this repository into the WHMCS installation at:

   ```text
   <WHMCS_ROOT>/modules/addons/oathost_payment_adapter/
   ```

   Keep the package's internal structure intact. Its server-to-server endpoint is `api.php`; `callback.php` is reserved for provider callbacks.
2. Generate a unique long random secret for this adapter only. For example, on a trusted admin shell:

   ```sh
   openssl rand -hex 48
   ```

   Save it in a password manager and use the exact same value on both sides below. Never commit it, put it in a URL, or share it in logs/support tickets.
3. Add these constants to WHMCS `configuration.php`, replacing the example URL and secret:

   ```php
   define('OATHOST_PAYMENT_ADAPTER_SECRET', 'paste-the-new-random-secret-here');
   define('OATHOST_PAYMENT_CALLBACK_BASE_URL', 'https://billing.example.com');
   define('OATHOST_PAYMENT_ALLOW_HTTP', false);
   define('OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE', 300);
   ```

   - `OATHOST_PAYMENT_ADAPTER_SECRET` must match portal `PAYMENT_ADAPTER_SECRET` exactly.
   - `OATHOST_PAYMENT_CALLBACK_BASE_URL` is the public HTTPS **WHMCS** base URL (include the installation subdirectory, e.g. `https://billing.example.com/whmcs`, if applicable). It is not the portal URL and must not include `/api.php`, a query string or credentials. If omitted, the add-on uses the WHMCS `SystemURL` setting.
   - Keep `OATHOST_PAYMENT_ALLOW_HTTP` set to boolean `false` in production.
   - `OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE` is clock skew in seconds, 30–900; 300 is the default. Keep the server clocks synchronized.
4. In WHMCS Admin, open **Configuration → System Settings → Addon Modules**, click **Activate** for **Oathost Payment Adapter**, click **Configure**, grant the required admin role access, and save. The add-on status screen reports configured/not configured only; it never prints the secret.
5. Restrict `/modules/addons/oathost_payment_adapter/api.php` to the portal server's outbound IP at the web server/firewall when possible. Keep the WHMCS site on HTTPS.

The M-Pesa adapter lazily creates its own private `mod_oathost_mpesa_attempts` attempt table in the WHMCS database; it is separate from the custom M-Pesa module's `mod_oathost_mpesa` table. Other operations use WHMCS `localAPI()` and documented WHMCS APIs and do not directly query WHMCS core tables. See `integrations/whmcs/oathost_payment_adapter/README.md` for the signed protocol and `integrations/whmcs/oathost_payment_adapter/adapters/README.md` for the gateway adapter contract.

## 2. Activate and configure the WHMCS payment gateway

1. In WHMCS Admin, open **Configuration → Apps & Integrations**, choose **Payments**, select **Bank Transfer**, and activate it if needed. WHMCS menu names can vary by version.
2. Configure the Bank Transfer display name and instructions, enable **Show on Order Form** as needed, and save. WHMCS documents this at [Bank Transfer](https://docs.whmcs.com/9-1/payments/payment-gateway-modules/bank-transfer/).
3. The portal discovers active methods from WHMCS `GetPaymentMethods`. The included adapter uses the module slug `banktransfer`; it needs no provider credential or provider callback.
4. For Paystack, keep the existing `paystack` module active, select test mode for sandbox, and save the matching test keys in WHMCS. The adapter selects `testSecretKey` or `liveSecretKey` from the module's `testMode` setting. Before customer use, complete the Paystack sandbox steps below and set the Paystack dashboard webhook to the public HTTPS add-on callback URL. Never copy provider keys into the portal `.env`.
5. For M-Pesa, keep the existing custom `mpesa` module active and configured with Daraja `environment`, the selected `activechannel` (`till` or `paybill`) and its shortcode/passkey settings, `consumerkey`, `consumersecret`, `callbacktoken` and `formsecret`. The portal adapter uses the active channel, Daraja credentials and `callbacktoken`; `formsecret` is for the custom module's own browser checkout. Require KES invoices and KE/Kenya clients. The portal invoice page provides an editable M-Pesa phone field for the STK Push recipient; numbers such as `07...` are sanitized and converted to `254...` automatically. The adapter falls back to the WHMCS `phonenumber` only when no portal phone is supplied. Never copy Daraja credentials into the portal `.env`.
6. To restrict Paystack to card payments only, set `PAYSTACK_CHANNELS=card` in the portal `.env` and rebuild the Laravel config cache; the portal passes the configured channels in the signed initiation request. For another online gateway, activate/configure its module and store its provider credentials in WHMCS only **after** a matching Oathost adapter is implemented, tested and registered under `integrations/whmcs/oathost_payment_adapter/adapters/{gateway}.php`.

The online adapters use this public callback URL:

```text
https://billing.example.com/modules/addons/oathost_payment_adapter/callback.php?gateway=<whmcs-gateway-slug>
```

For Paystack, replace `<whmcs-gateway-slug>` with `paystack`. Keep the existing WHMCS Paystack gateway module active and its keys configured in WHMCS. After sandbox validation, set the Paystack dashboard webhook to `https://billing.example.com/modules/addons/oathost_payment_adapter/callback.php?gateway=paystack`. The existing WHMCS client-area browser callback remains `/modules/gateways/callback/paystack.php`; the add-on ignores signed webhook events with references outside its own portal format, so verify both checkout paths before changing a live webhook target.

For M-Pesa, replace `<whmcs-gateway-slug>` with `mpesa`. The adapter appends the module's `callbacktoken` as `&token=...` and sends that URL in each Daraja STK Push request, so no Daraja dashboard webhook URL is configured. Safaricom must be able to reach the public HTTPS add-on callback from the internet. The existing custom module callback at `/modules/gateways/callback/mpesa.php?token=...` remains separate for its own client-area checkout. The callback token is a secret in the URL; keep it out of logs and rotate it together with the WHMCS module setting if exposed.

The local development callback base is HTTP/private and cannot receive Paystack or Safaricom callbacks. Provider callbacks go directly to WHMCS, never through Laravel. The bundled Bank Transfer adapter rejects callback requests because manual bank transfer has no signed provider callback protocol.

## Order-to-invoice handoff

The portal cart's continue button posts directly to order creation (`POST /checkout`) instead of rendering a separate checkout page. After WHMCS creates the order, the customer is redirected straight to the portal invoice page (`/invoices/{invoice}`), where they choose a payment method and enter the M-Pesa phone number. When an account still needs sign-up, email verification or setup, the portal returns the customer to their cart instead of the custom checkout page.

The payment initiation route is limited to 30 requests per minute per account and invoice. A Safaricom/Daraja HTTP 429 or “Too Many Requests” response is reported as a temporary rate-limit error instead of a generic failure; wait a few seconds before retrying. Active M-Pesa attempts still prevent duplicate STK Push prompts for the same invoice.

## 3. Fill the portal `.env`

Use the real public WHMCS base URL and generated credentials. If WHMCS is installed in a subdirectory, include that directory in both URLs. The portal appends `/includes/api.php` to `WHMCS_URL`.

```dotenv
# WHMCS External API: customer, invoice, payment-method and order operations.
WHMCS_URL=https://billing.example.com
WHMCS_API_IDENTIFIER=<WHMCS-generated-identifier>
WHMCS_API_SECRET=<WHMCS-generated-api-secret>
WHMCS_CONNECT_TIMEOUT=5
WHMCS_TIMEOUT=15

# Oathost signed payment-adapter API: portal -> WHMCS add-on api.php.
PAYMENT_ADAPTER_URL=https://billing.example.com/modules/addons/oathost_payment_adapter/api.php
PAYMENT_ADAPTER_SECRET=<same-random-secret-as-OATHOST_PAYMENT_ADAPTER_SECRET>
PAYMENT_ADAPTER_ALLOW_HTTP=false
PAYMENT_ADAPTER_CONNECT_TIMEOUT=5
PAYMENT_ADAPTER_TIMEOUT=15
# Optional comma-separated or JSON list of Paystack channels; blank uses Paystack defaults.
PAYSTACK_CHANNELS=

# Portal return/cancel route prefixes; keep these defaults.
PAYMENT_RETURN_PATH=/payments/return
PAYMENT_CANCEL_PATH=/payments/cancel
```

| Variable | What to enter |
|---|---|
| `WHMCS_URL` | Public WHMCS system base URL only, e.g. `https://billing.example.com` or `https://billing.example.com/whmcs`. Do not append `/includes/api.php`, credentials, query parameters or a fragment. |
| `WHMCS_API_IDENTIFIER` | Identifier from a dedicated WHMCS API credential assigned to the least-privilege portal API role. |
| `WHMCS_API_SECRET` | Secret paired with that API identifier. It is not the payment-adapter secret. |
| `WHMCS_CONNECT_TIMEOUT=5` | Maximum seconds for connecting to WHMCS `includes/api.php`. |
| `WHMCS_TIMEOUT=15` | Maximum total duration for one WHMCS External API request. It must be at least as large as the connect timeout. |
| `PAYMENT_ADAPTER_URL` | Full HTTPS URL to the add-on's `api.php`, including `/modules/addons/oathost_payment_adapter/api.php`. Do not use `callback.php` here. |
| `PAYMENT_ADAPTER_SECRET` | The exact same high-entropy secret as `OATHOST_PAYMENT_ADAPTER_SECRET` in WHMCS `configuration.php`. Generate it separately from the API and hook secrets. |
| `PAYMENT_ADAPTER_ALLOW_HTTP=false` | Keep false in production. HTTP is accepted only with `true` in Laravel `local`/`testing`; WHMCS also needs `OATHOST_PAYMENT_ALLOW_HTTP=true` for local development. |
| `PAYMENT_ADAPTER_CONNECT_TIMEOUT=5` | Maximum seconds to establish the connection to the add-on endpoint. |
| `PAYMENT_ADAPTER_TIMEOUT=15` | Maximum total duration for the signed adapter request; keep it greater than or equal to the connect timeout. |
| `PAYSTACK_CHANNELS` | Optional Paystack checkout channels passed to Paystack's transaction initialize API. Use comma-separated values such as `card` (card only), `card,bank_transfer`, or a JSON array such as `["card"]`. Leave blank to use the Paystack account defaults. Common values: `card`, `bank`, `ussd`, `qr`, `mobile_money`, `bank_transfer`. |
| `PAYMENT_RETURN_PATH=/payments/return` | Portal route prefix sent as the return URL. Laravel appends the invoice ID. Keep the leading slash. |
| `PAYMENT_CANCEL_PATH=/payments/cancel` | Portal route prefix sent as the cancel URL. Laravel appends the invoice ID. Keep the leading slash. |

`PAYMENT_ADAPTER_URL` and `OATHOST_PAYMENT_CALLBACK_BASE_URL` may use the same WHMCS host but have different purposes: the portal URL ends in `api.php`; the callback base is used to construct provider callbacks back to WHMCS. The return/cancel URLs point to the portal, not WHMCS.

The WHMCS API role should include the portal actions for enabled features. Payment and order flows use `GetPaymentMethods`, `GetInvoices`, `GetInvoice`, `GetTransactions`, `AddOrder`, `GetOrders`, and `AcceptOrder`; customer creation additionally uses `GetClientsDetails` and `AddClient`. The add-on's internal `localAPI()` calls do not use the portal's External API credentials or role. See [Integrations](INTEGRATIONS.md) for the full portal action list.

## 4. Apply the environment and restart workers

Edit the production `.env` as the site user, keep it outside the web root and protect it with restrictive permissions. Then rebuild Laravel's config cache as `myoat9367`:

```sh
cd /home/my.oathost.com/portal-app
/usr/local/lsws/lsphp83/bin/php artisan config:clear
/usr/local/lsws/lsphp83/bin/php artisan config:cache
/usr/local/lsws/lsphp83/bin/php artisan queue:restart
```

Use the actual app path and PHP 8.3 binary if they differ. `queue:restart` signals long-running workers to reload config after their current job; systemd/Supervisor must bring them back up. Do not run these app commands as root.

## 5. Verify the supported Bank Transfer flow

Use WHMCS staging or a dedicated test invoice first; do not test a live charge with a real customer.

1. Confirm the add-on is active in WHMCS and its status page reports the adapter secret and callback base as configured (without displaying the secret).
2. Confirm Bank Transfer is active/configured in WHMCS and the portal API role includes `GetPaymentMethods`. Confirm the method appears on a test invoice's payment page.
3. Sign in to the portal as a provisioned test customer and open an **unpaid test invoice**. Choose Bank Transfer. The portal sends a signed request to `PAYMENT_ADAPTER_URL`; the pending page should show the configured instructions or generic fallback/reference. It should not redirect to a card processor.
4. Mark that test invoice paid through WHMCS administration. Refresh the portal invoice/payment page; it should show paid only after WHMCS reports it paid.
5. Check portal and WHMCS logs for generic success/failure context. The adapter intentionally does not log raw request bodies, HMAC signatures, provider payloads or secrets.

## 6. Verify Paystack in sandbox before enabling it for customers

1. In WHMCS, set Paystack test mode and test secret/public keys. Use an unpaid test invoice in a Paystack-supported currency.
2. Ensure the Oathost add-on callback base is publicly reachable by Paystack over HTTPS, and set the Paystack dashboard webhook to `.../callback.php?gateway=paystack`. If `PAYSTACK_CHANNELS=card` is set, confirm the hosted checkout page offers only card.
3. Initiate Paystack from the portal, complete a Paystack sandbox payment, and confirm the customer returns to the portal and WHMCS records exactly one transaction.
4. Retry a webhook delivery and confirm it is acknowledged without a duplicate transaction. Confirm an invalid webhook signature is rejected and an amount/currency mismatch is not recorded.
5. Test abandoned checkout and confirm the invoice remains unpaid. Separately verify the existing WHMCS client-area Paystack checkout still works with its `/modules/gateways/callback/paystack.php` browser callback.
6. Only after sandbox verification, configure live keys in WHMCS and update the Paystack dashboard webhook if required. The adapter implementation in this repository has not yet been provider-tested or live-verified.

## 7. Verify M-Pesa in sandbox before enabling it for customers

1. Use an isolated WHMCS staging/sandbox setup with the existing custom `mpesa` module configured in sandbox mode. Select the active channel and save its shortcode/store/passkey settings, `consumerkey`, `consumersecret` and `callbacktoken`. Keep `formsecret` set for the custom module's own checkout.
2. Confirm the add-on's public HTTPS callback base is reachable from the internet, the client is in `KE`/Kenya, and the invoice is in KES. The invoice page's M-Pesa phone field is editable and defaults to the account phone. The adapter uses the invoice balance (or total if balance is unavailable), rounded up to whole KES.
3. Initiate M-Pesa from the portal. The portal should redirect to the invoice page and show a 90-second status popup with a spinner and countdown. The popup polls `GET /invoices/{invoice}/payment-status` (120 requests/minute) without marking the invoice paid. The customer should receive an STK Push prompt on the phone number entered in the payment panel. Confirm the callback URL sent to Daraja includes `callback.php?gateway=mpesa&token=...`.
4. Complete the sandbox STK Push with the Daraja test number/PIN. The popup should redirect to the portal receipt/payment page (`payments.return`) after WHMCS reports the invoice paid. Confirm WHMCS records exactly one transaction with the M-Pesa receipt as `transid`, the invoice becomes paid, and the portal shows paid only after WHMCS does.
5. Reject or cancel the sandbox prompt to confirm the popup reports failure and offers **Try M-Pesa again**. Let the 90-second countdown expire to confirm it stops polling, shows a timeout message and offers retry.
6. Replay the callback and confirm it is acknowledged without a duplicate transaction. Confirm an invalid/missing callback token, a wrong amount, an already-used receipt and a non-KES invoice are not recorded. Failed/cancelled STK requests should move the attempt to `failed`; receipt/amount mismatches should move it to `review` for administrator reconciliation.
7. Check the add-on-owned `mod_oathost_mpesa_attempts` table only for diagnostics; do not edit WHMCS invoices/transactions outside WHMCS. A timed-out STK request with no CheckoutRequestID saved requires administrator reconciliation if Safaricom later delivers an unmatched callback.
8. Only after sandbox verification, switch the custom `mpesa` module to production credentials/channel settings and confirm a small live payment. The adapter implementation in this repository has not yet been provider-tested or live-verified.

## Troubleshooting

| Symptom | Check |
|---|---|
| Portal says payment could not be started | Confirm `PAYMENT_ADAPTER_URL` reaches WHMCS `api.php`, the add-on is installed/active, the portal host can reach HTTPS port 443, and the portal/WHMCS adapter secrets match. |
| Add-on returns signature/timestamp failure | Compare `PAYMENT_ADAPTER_SECRET` with `OATHOST_PAYMENT_ADAPTER_SECRET`; synchronize server clocks; verify the tolerance is 30–900 seconds and both sides use the expected value. |
| No payment methods appear | Confirm the gateway is active/available for the invoice and the portal API role permits `GetPaymentMethods`. |
| Gateway appears but adapter says unsupported/unconfigured | The WHMCS gateway module is active but no matching `adapters/{gateway}.php` is installed, or the Paystack active test/live secret key is missing or mismatched with `testMode`, or the M-Pesa environment/channel/credentials/`callbacktoken` are incomplete. `banktransfer`, `paystack` and `mpesa` adapters are included in this package. |
| Bank instructions are generic | Set non-empty Bank Transfer Instructions in the WHMCS gateway configuration and re-test; the portal falls back to safe generic instructions otherwise. |
| M-Pesa initiation is rejected | Confirm the invoice is KES, the client country is `KE`/`Kenya`, the entered M-Pesa phone is a valid Kenyan mobile number, and the selected `activechannel` has all shortcode/store/passkey values configured. |
| M-Pesa says “too many requests” | The portal allows 30 initiation attempts per minute per account/invoice, and Safaricom can also rate-limit Daraja. Wait a few seconds and retry; confirm an active attempt is not blocking a duplicate prompt. |
| Status popup keeps checking or times out | The popup polls the invoice status for up to 90 seconds. Check WHMCS/portal logs for WHMCS API or adapter errors, and check Payment history. If WHMCS reports the invoice paid, reloading should show paid; otherwise retry once the previous attempt is no longer active. |
| M-Pesa callback returns 400/502 | Confirm Safaricom can reach the public HTTPS add-on callback, the `callbacktoken` in the module matches the token received in the query string, and the `CheckoutRequestID` belongs to an attempt in `mod_oathost_mpesa_attempts`. A callback unmatched after 7 retries is rejected; check WHMCS activity logs for administrator reconciliation. |
| M-Pesa payment is in `review` | Inspect the attempt's `result_description` and WHMCS transactions. Do not record the payment twice; resolve amount/receipt mismatches or duplicate receipts manually in WHMCS, then re-check the portal status. |
| Portal still uses old values | Run `config:clear`, then `config:cache`, and `queue:restart` using the CyberPanel PHP binary and app/site user. |
| Return page says unpaid after customer returns | Expected until WHMCS reports the invoice paid. Browser/provider returns do not mark invoices paid in Laravel. |

Official WHMCS references: [Payment Gateways](https://docs.whmcs.com/9-1/payments/payment-gateways/), [Configure a Payment Gateway](https://docs.whmcs.com/9-1/payments/payment-gateway-tutorials/configure-a-payment-gateway/), [Addon Modules](https://docs.whmcs.com/9-1/addon-modules/addon-modules/), and [Bank Transfer](https://docs.whmcs.com/9-1/payments/payment-gateway-modules/bank-transfer/).
