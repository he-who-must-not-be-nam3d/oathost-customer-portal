# First-time VPS installation

This ZIP contains the WHMCS **Oathost Payment Adapter add-on**. It is separate from the Paystack gateway module and the custom M-Pesa gateway module. Do not upload these files over `modules/gateways/paystack.php` or the files under `modules/gateways/mpesa*`.

The archive layout is:

```text
oathost_payment_adapter/
  api.php
  callback.php
  oathost_payment_adapter.php
  bootstrap.php
  adapters/
  src/
  whmcs.json
  README.md
  VPS_INSTALL.md
```

## 1. Upload and extract

1. Identify the WHMCS root on the VPS. It is the directory containing `init.php`, `configuration.php`, `admin/`, and `modules/`.
2. Back up `configuration.php` and the existing WHMCS installation before changing production.
3. Upload `oathost-payment-adapter-vps.zip` to the VPS and extract it **into** `<WHMCS_ROOT>/modules/addons/`. The resulting path must be:

   ```text
   <WHMCS_ROOT>/modules/addons/oathost_payment_adapter/api.php
   ```

   For example:

   ```sh
   unzip oathost-payment-adapter-vps.zip -d /path/to/whmcs/modules/addons/
   ```

4. Preserve the WHMCS site's existing file ownership. Ensure the PHP-FPM user can read the files and traverse directories (typically directories `755`, files `644`). Do not make the add-on writable by everyone.
5. Confirm the bundled adapter files are present:

   ```text
   modules/addons/oathost_payment_adapter/adapters/banktransfer.php
   modules/addons/oathost_payment_adapter/adapters/paystack.php
   modules/addons/oathost_payment_adapter/adapters/mpesa.php
   modules/addons/oathost_payment_adapter/src/Adapters/PaystackAdapter.php
   modules/addons/oathost_payment_adapter/src/Adapters/PaystackClient.php
   modules/addons/oathost_payment_adapter/src/Adapters/MpesaAdapter.php
   modules/addons/oathost_payment_adapter/src/Adapters/MpesaClient.php
   modules/addons/oathost_payment_adapter/src/Adapters/MpesaAttemptStore.php
   ```

## 2. Configure the WHMCS add-on

Generate a new high-entropy secret for the VPS. Do not reuse the local development secret or place the secret in the ZIP:

```sh
openssl rand -hex 48
```

Add the following to the live WHMCS `configuration.php`, substituting the public HTTPS WHMCS base URL and generated secret:

```php
define('OATHOST_PAYMENT_ADAPTER_SECRET', 'GENERATED_SHARED_SECRET');
define('OATHOST_PAYMENT_CALLBACK_BASE_URL', 'https://billing.example.com');
define('OATHOST_PAYMENT_ALLOW_HTTP', false);
define('OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE', 300);
```

`OATHOST_PAYMENT_CALLBACK_BASE_URL` is the public WHMCS base URL. Include a WHMCS subdirectory if present; do not append `/admin`, `api.php`, a query string, or credentials.

In WHMCS Admin, open **Configuration → System Settings → Addon Modules**, activate **Oathost Payment Adapter**, configure its admin-role access, and save.

## 3. Configure the portal connection

Set these values in the portal's protected production `.env`:

```dotenv
PAYMENT_ADAPTER_URL=https://billing.example.com/modules/addons/oathost_payment_adapter/api.php
PAYMENT_ADAPTER_SECRET=THE_SAME_GENERATED_SHARED_SECRET
PAYMENT_ADAPTER_ALLOW_HTTP=false
PAYMENT_ADAPTER_CONNECT_TIMEOUT=5
PAYMENT_ADAPTER_TIMEOUT=15
# Optional: restrict Paystack hosted checkout channels, e.g. PAYSTACK_CHANNELS=card
PAYSTACK_CHANNELS=
```

The portal and WHMCS values for the shared secret must match. Keep Paystack and Daraja secret/pass keys only in WHMCS gateway configuration; never put them in the portal `.env` or this package. After changing portal environment values, rebuild Laravel's config cache using the production PHP binary and portal service account.

Where practical, restrict `api.php` to the portal server's outbound IP. Keep `callback.php` publicly reachable over HTTPS so Paystack and Safaricom can deliver provider callbacks. The M-Pesa adapter appends the active module's `callbacktoken` to the callback URL; keep that token secret and rotate it with the WHMCS module setting if exposed.

## 4. Prepare Paystack, M-Pesa and currency settings

- Confirm the existing WHMCS Paystack gateway module is installed and active at `modules/gateways/paystack.php`. The Oathost package does not replace that module. Optionally set `PAYSTACK_CHANNELS=card` (or a comma-separated/JSON channel list) in the portal `.env` to restrict Paystack checkout channels; leave it blank for Paystack defaults.
- Confirm the existing custom M-Pesa gateway module (`modules/gateways/mpesa.php` and its callback/status files) is installed and active. The Oathost package does not replace the custom module or its `mod_oathost_mpesa` table.
- For M-Pesa, configure the module's Daraja `environment`, `activechannel` (`till` or `paybill`), selected channel shortcode/store/passkey settings, `consumerkey`, `consumersecret`, `callbacktoken` and `formsecret`. The portal adapter uses the active channel, Daraja credentials and `callbacktoken`; `formsecret` remains for the custom module's own browser checkout.
- M-Pesa initiation requires KES invoices and WHMCS clients in `KE`/Kenya. The portal invoice page accepts an editable M-Pesa phone number for the STK Push recipient; the adapter falls back to the WHMCS `phonenumber` when no portal phone is supplied. The adapter rounds the invoice balance up to whole KES. Ensure client country data is maintained in WHMCS.
- The M-Pesa adapter lazily creates its own `mod_oathost_mpesa_attempts` table on first use. Confirm the WHMCS database user has normal create/alter access during installation, or create the table beforehand from the schema in `MpesaAttemptStore.php`. Do not edit WHMCS invoice/transaction tables directly.
- Keep the Paystack key mode and WHMCS `testMode` aligned. On a production gateway serving customers, do not switch its shared `testMode` setting to test mode for a sandbox run; use staging or another isolated WHMCS environment.
- Configure the invoice/client currency to one the active provider supports. Paystack sends the WHMCS invoice currency and does not silently convert; M-Pesa requires KES.
- The portal must call this VPS add-on's `api.php`; the local development invoice and local adapter URL are not shared with the VPS.

## 5. Configure provider callbacks

For Paystack, after sandbox validation, set the Paystack dashboard webhook URL to:

```text
https://billing.example.com/modules/addons/oathost_payment_adapter/callback.php?gateway=paystack
```

Paystack dashboard webhook configuration is account-wide. Confirm the existing WHMCS Client Area Paystack flow still completes before changing a production webhook target. The gateway's per-transaction browser return will also use this Oathost callback and then redirect the customer to the portal.

For M-Pesa, no Daraja dashboard webhook URL is configured. The adapter sends this callback URL (with the module's `callbacktoken` appended as `&token=...`) in each STK Push request:

```text
https://billing.example.com/modules/addons/oathost_payment_adapter/callback.php?gateway=mpesa
```

Safaricom must be able to reach that public HTTPS URL. The existing custom module callback at `/modules/gateways/callback/mpesa.php?token=...` remains separate for its own client-area checkout; do not point the custom module at the add-on callback.

## 6. Verify before live customer use

Use a staging WHMCS or a dedicated sandbox setup and a test customer/invoice:

1. Confirm the add-on is active and the portal can reach its HTTPS `api.php` endpoint.
2. Use a Paystack-supported currency and sandbox credentials, and separately a KES invoice plus KE/Kenya client with a valid Kenyan phone and Daraja sandbox credentials, in isolated WHMCS setups.
3. Initiate from the portal, complete a sandbox payment, and confirm the customer returns to the portal and WHMCS records one transaction. For M-Pesa, confirm the STK prompt arrives, the callback records one transaction using the M-Pesa receipt as `transid`, and replaying the callback does not duplicate it.
4. Confirm duplicate callback delivery does not create duplicate payments and the existing WHMCS Client Area flows for Paystack and the custom M-Pesa module still work. Confirm M-Pesa rejects missing/invalid callback tokens, wrong amounts, duplicate receipts and non-KES invoices, and moves receipt/amount mismatches to `review`.
5. Only then enable the live provider configuration, Paystack webhook arrangement and M-Pesa production channel for live customer payments.

The local development callback uses a private Tailscale address and HTTP. Paystack's and Safaricom's servers cannot reach that address; it is not a production callback URL.

For the API contract, gateway behavior, and troubleshooting, see `README.md` and `adapters/README.md`.
