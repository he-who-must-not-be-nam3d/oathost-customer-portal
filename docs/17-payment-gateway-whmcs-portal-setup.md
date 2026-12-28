# 17. Payment gateway setup: WHMCS and the portal

This guide explains the portal-to-WHMCS payment adapter, where to configure each secret/URL, and how to verify the payment flow. WHMCS remains the authority for gateway credentials, transactions, invoice state and payment confirmation. The portal never collects card details or marks an invoice paid.

## Supported gateway status

The WHMCS add-on currently includes a **manual `banktransfer` adapter**. It shows WHMCS Bank Transfer instructions on the portal's pending page. Staff record/confirm the payment in WHMCS, and the portal shows the invoice as paid after WHMCS reports that status.

There is **no online-provider adapter** for Stripe, PayPal, M-Pesa, KCB, NCBA or other gateways in this package yet. Activating an online gateway in WHMCS alone does not make it work through the portal's signed adapter. The portal currently lists active methods returned by WHMCS `GetPaymentMethods`; don't expose a gateway to portal customers until a matching `adapters/{gateway}.php` implementation is installed and tested. If WHMCS must keep another method active for its own Client Area, a portal-side gateway allowlist is needed before exposing that method in the portal.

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

The package creates no WHMCS database tables and does not query WHMCS tables directly. See `integrations/whmcs/oathost_payment_adapter/README.md` for the signed protocol and `integrations/whmcs/oathost_payment_adapter/adapters/README.md` for the gateway adapter contract.

## 2. Activate and configure the WHMCS payment gateway

1. In WHMCS Admin, open **Configuration → Apps & Integrations**, choose **Payments**, select **Bank Transfer**, and activate it. WHMCS menu names can vary by version.
2. Configure the Bank Transfer display name and instructions, enable **Show on Order Form** as needed, and save. WHMCS documents this at [Bank Transfer](https://docs.whmcs.com/9-1/payments/payment-gateway-modules/bank-transfer/).
3. The portal discovers active methods from WHMCS `GetPaymentMethods`. The included adapter uses the module slug `banktransfer`; it needs no provider credential or provider callback.
4. For a future online gateway, activate/configure its module and store its provider credentials in WHMCS only **after** a matching Oathost adapter is implemented, tested and registered under `integrations/whmcs/oathost_payment_adapter/adapters/{gateway}.php`.

An online provider adapter may use this public callback URL once its implementation is ready:

```text
https://billing.example.com/modules/addons/oathost_payment_adapter/callback.php?gateway=<whmcs-gateway-slug>
```

Provider callbacks go directly to WHMCS, never through Laravel. The bundled Bank Transfer adapter rejects callback requests because manual bank transfer has no signed provider callback protocol.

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

For a future online gateway, additionally test provider sandbox/credentials in WHMCS, redirect/return behavior, callback delivery to the HTTPS WHMCS `callback.php` URL, provider signature rejection, duplicate callback idempotency, and WHMCS-authoritative invoice status. Implement and test its adapter before enabling it for portal users.

## Troubleshooting

| Symptom | Check |
|---|---|
| Portal says payment could not be started | Confirm `PAYMENT_ADAPTER_URL` reaches WHMCS `api.php`, the add-on is installed/active, the portal host can reach HTTPS port 443, and the portal/WHMCS adapter secrets match. |
| Add-on returns signature/timestamp failure | Compare `PAYMENT_ADAPTER_SECRET` with `OATHOST_PAYMENT_ADAPTER_SECRET`; synchronize server clocks; verify the tolerance is 30–900 seconds and both sides use the expected value. |
| No payment methods appear | Confirm the gateway is active/available for the invoice and the portal API role permits `GetPaymentMethods`. |
| Gateway appears but adapter says unsupported/unconfigured | The WHMCS gateway module is active but no matching `adapters/{gateway}.php` is installed. Only the bundled manual `banktransfer` adapter is currently supported. |
| Bank instructions are generic | Set non-empty Bank Transfer Instructions in the WHMCS gateway configuration and re-test; the portal falls back to safe generic instructions otherwise. |
| Portal still uses old values | Run `config:clear`, then `config:cache`, and `queue:restart` using the CyberPanel PHP binary and app/site user. |
| Return page says unpaid after customer returns | Expected until WHMCS reports the invoice paid. Browser/provider returns do not mark invoices paid in Laravel. |

Official WHMCS references: [Payment Gateways](https://docs.whmcs.com/9-1/payments/payment-gateways/), [Configure a Payment Gateway](https://docs.whmcs.com/9-1/payments/payment-gateway-tutorials/configure-a-payment-gateway/), [Addon Modules](https://docs.whmcs.com/9-1/addon-modules/addon-modules/), and [Bank Transfer](https://docs.whmcs.com/9-1/payments/payment-gateway-modules/bank-transfer/).
