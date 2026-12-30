# 16. First deployment: WHMCS, customer import, products and Google sign-in

This runbook configures a deployed portal to use WHMCS and Google OAuth for the first time. The portal uses WHMCS as the source of truth for customers, products, prices, orders and billing; it does not copy the catalog into a local database or access the WHMCS database directly.

For the CyberPanel host-specific deployment steps, see [Deploying on a CyberPanel VPS](15-deploy-cyberpanel-vps.md). For implementation details, see [Integrations](INTEGRATIONS.md), [Account setup and customer import](2-email-verification-account-setup.md), and [Store and order handoff](8-store-and-order-handoff.md).

## Before starting

- Finish the base deployment, HTTPS, database migrations, SMTP setup, Redis, queue worker and scheduler. Use the same PHP binary and site user as the deployed application.
- Have the public portal URL, WHMCS system URL, stable portal outbound IP (if available), and Google Cloud project ready.
- Use a WHMCS staging/test system first when available. Do not send customer invitations until the dry-run results, email delivery and portal URL have been checked.
- Keep `WHMCS_SYNC_ENABLED=false` during initial API credential setup and customer import. The one-time customer import described below does not depend on scheduled reconciliation.

## 1. Create a WHMCS API role and credential

The portal calls the WHMCS legacy External API at `{WHMCS_URL}/includes/api.php` using an API identifier and secret. It does not use a WHMCS administrator username/password. WHMCS menu names can differ by version; the current WHMCS guide is [API Credentials](https://docs.whmcs.com/9-1/system/authentication/api-credentials/) and the API authentication reference is [Authenticating with API Credentials](https://developers.whmcs.com/api/authentication/).

1. In WHMCS, open **Configuration → System Settings → Manage API Credentials**.
2. On **API Roles**, create a dedicated role, for example `Oathost Portal`. Do not give it every API permission by default.
3. Enable only the API actions needed for the portal features that will be used. Use the table below to select them. The minimal set for importing existing customers and displaying the catalog/domain prices is `GetClients`, `GetProducts`, and `GetTLDPricing`.
4. On **API Credentials**, generate a separate credential for the portal's WHMCS administrator account, assign the role, and copy the identifier and secret into a password manager or directly into the protected production `.env`. WHMCS shows the secret when it is generated; if it is lost, generate a replacement and revoke the old credential.
5. Restrict API access to the portal server's stable outbound IP in WHMCS, when that feature is available. If the portal host does not have a fixed IP, resolve that before relying on an IP allowlist.

### API actions by feature

| Portal feature | WHMCS API actions |
|---|---|
| One-time import of existing clients | `GetClients` |
| New portal registration/provisioning and contact updates | `GetClientsDetails`, `AddClient`, `UpdateClient` |
| Product store and domain pricing | `GetProducts`, `GetTLDPricing` |
| Public domain availability lookup | `DomainWhois` |
| Dashboard, services, domains, billing, payments, announcements | `GetClientsProducts`, `GetClientsDomains`, `GetInvoices`, `GetInvoice`, `GetTransactions`, `GetAnnouncements` |
| Portal order creation and paid-order acceptance | `GetPaymentMethods`, `AddOrder`, `GetOrders`, `AcceptOrder` |
| Support tickets and attachments | `GetTickets`, `GetTicket`, `GetSupportDepartments`, `OpenTicket`, `AddTicketReply`, `UpdateTicket`, `GetTicketAttachment` |
| Nameserver and auto-renewal changes | `DomainUpdateNameservers`, `UpdateClientDomain` |

`GetClients` is specifically needed by the bulk import because it reads the WHMCS client directory. If no later process needs that directory listing, it can be removed from the API role after the import. `AddClient` is for new portal registrations; the bulk importer does not create WHMCS clients. Ticket creation uses all departments returned by WHMCS; set `WHMCS_SUPPORT_DEPARTMENT_IDS` only if you need to restrict them.

For standalone domain checkout, add `DomainWhois`, `GetTLDPricing`, `GetPaymentMethods`, and `AddOrder`; paid-order processing also needs `GetOrders` and `AcceptOrder`. The new account must complete normal WHMCS provisioning (`GetClientsDetails`/`AddClient`) before order submission. `DomainWhois` is used only for availability status; WHMCS's raw WHOIS body is not used to infer nameservers. `GetTLDPricing` without `clientid` uses the WHMCS default currency for guests; a signed-in provisioned customer uses `clientid` for that customer's pricing. `nameserver1`–`nameserver5` are `AddOrder` parameters, not separate API actions.

Official references: [DomainWhois](https://developers.whmcs.com/api-reference/domainwhois/), [GetTLDPricing](https://developers.whmcs.com/api-reference/gettldpricing/), and [AddOrder](https://developers.whmcs.com/api-reference/addorder/).

For the complete current action inventory, see `docs/INTEGRATIONS.md`. The actions above reflect portal API calls; the WHMCS-side webhook uses `localAPI()` inside WHMCS and is configured separately.

## 2. Add WHMCS credentials to the portal environment

Edit the production `.env` as the application/site user. Set the WHMCS system URL (including any installation subdirectory, but not `/includes/api.php`) and the API credential pair:

```dotenv
WHMCS_URL=https://billing.example.com
WHMCS_API_IDENTIFIER=<generated-identifier>
WHMCS_API_SECRET=<generated-secret>
WHMCS_SYNC_ENABLED=false
WHMCS_STORE_CACHE_SECONDS=300
```

Use the real WHMCS system URL in place of the example. Keep the URL on HTTPS. The portal appends `/includes/api.php` to this value. Do not put credentials in source control, paste them into support tickets, or include them in logs. The current WHMCS client sends `WHMCS_API_IDENTIFIER` and `WHMCS_API_SECRET`; do not substitute a staff password.

After changing `.env`, clear and rebuild Laravel's configuration cache so the running application uses the saved values. On the CyberPanel deployment, run as `myoat9367` from the application root:

```sh
cd /home/my.oathost.com/portal-app
/usr/local/lsws/lsphp83/bin/php artisan config:clear
/usr/local/lsws/lsphp83/bin/php artisan config:cache
/usr/local/lsws/lsphp83/bin/php artisan queue:restart
```

Use the site's actual PHP binary and app path if they differ. `queue:restart` signals long-running workers to reload configuration after their current job; ensure the service manager brings them back up.

## 3. Verify access, then import existing customers

First verify the WHMCS credential and `GetClients` permission with a no-write dry run. The mailer must be a real, tested SMTP/production mail transport before invitations are sent; `MAIL_MAILER=log` cannot send invitations.

```sh
/usr/local/lsws/lsphp83/bin/php artisan portal:users:import-whmcs --dry-run
```

Review the total and planned actions. The importer:

- Reads the WHMCS client directory in pages using `GetClients`.
- Imports active clients with valid, unique email addresses only. Inactive clients, invalid/duplicate addresses and email/ID conflicts are skipped and counted.
- Links an already-active, verified portal account by exact normalized email when it has no WHMCS customer ID.
- Creates disabled portal accounts for eligible customers who do not already have an account. It does not import WHMCS passwords or call `AddClient`.
- Sends an invitation that asks the customer to verify mailbox ownership with a six-digit email code and set a new portal password. The invitation expires after seven days; the OTP expires after ten minutes.

When the counts look right, send invitations interactively:

```sh
/usr/local/lsws/lsphp83/bin/php artisan portal:users:import-whmcs --send-invitations
```

Confirm at the prompt. `--yes` skips that confirmation and should be used only for an intentional, reviewed automated run:

```sh
/usr/local/lsws/lsphp83/bin/php artisan portal:users:import-whmcs --send-invitations --yes
```

Re-running the command is safe for already-invited or active accounts. Use `--resend` with `--send-invitations` only when intentionally rotating and resending outstanding invitations. Invitation and code email bodies can be edited in `resources/views/emails/whmcs-portal-invitation.blade.php` and `resources/views/emails/whmcs-portal-password-code.blade.php`.

### Import is different from scheduled synchronization

`portal:users:import-whmcs` is a one-time/manual customer directory import and can run while `WHMCS_SYNC_ENABLED=false`. The setting `WHMCS_SYNC_ENABLED=true` enables scheduled reconciliation of customers already linked to portal accounts; it does not replace the initial `GetClients` import. Enable scheduled reconciliation only after API permissions, Redis workers and the Laravel scheduler are working, then watch the first run in logs and `whmcs_sync_states`. See [WHMCS webhook and reconciliation](12-whmcs-webhook-and-reconciliation.md).

## 4. Set up products and domain pricing in WHMCS

Configure the sellable catalog in WHMCS; the portal reads it on demand through `GetProducts` and `GetTLDPricing`. The portal does not create or edit WHMCS products.

1. In WHMCS, open **Configuration → System Settings → Products/Services** and create product groups before products. Keep group names and product names/descriptions customer-ready.
2. Create each product and assign it to the correct group. Configure the product type/module and WHMCS provisioning settings, customer-facing description, billing type, enabled billing cycles and prices. Set up configurable options and custom fields in WHMCS when customers need to select options during portal checkout.
3. Check each product's order-form visibility/status and test it in WHMCS. Only configure prices and features that are intended to be sold through the portal.
4. If selling domain registration or transfer, configure registrar modules and TLDs under **Configuration → System Settings → Domain Pricing**. Enable the required registration/transfer terms and prices per currency. The portal uses `GetTLDPricing` to determine the offered TLDs and whether register/transfer options are available.
5. Confirm WHMCS currencies and the test customer's assigned currency. Product prices shown by the portal use the authenticated customer's WHMCS currency; TLD pricing is requested with that customer's WHMCS client ID.
6. Configure active WHMCS payment methods before testing order checkout. Portal checkout uses `GetPaymentMethods` and creates orders with `AddOrder`; paid-order acceptance is handled from a verified WHMCS `order.paid` event.

See the official WHMCS guides for [products](https://docs.whmcs.com/9-1/products/product-tutorials/create-a-product/), [product groups](https://docs.whmcs.com/8-11/products/product-tutorials/create-a-product-group/), and [domain pricing](https://docs.whmcs.com/9-1/domains/pricing-and-configuration/domain-pricing/). WHMCS navigation labels may differ between versions.

### Verify the portal catalog

After configuring API access and WHMCS catalog data, sign in with a provisioned portal customer and open `/store`. Confirm the expected products, descriptions, billing cycles, prices, option fields and currency. Open a product that supports domain registration/transfer and verify its available TLD options. Confirm the actual portal result set; do not assume every WHMCS order-form visibility setting is mirrored by the portal. If WHMCS data was just changed, allow up to `WHMCS_STORE_CACHE_SECONDS` (default 300 seconds; minimum 30) for the read-through cache to expire. Product/TLD data remains in WHMCS and is not copied into a portal catalog table.

Before enabling real checkout, verify WHMCS module/provisioning settings and payment methods end to end in a safe test environment. Portal `AddOrder` calls suppress WHMCS order/invoice emails (`noemail` and `noinvoiceemail`); do not rely on those emails for portal login or service credential delivery.

## 5. Configure Google OAuth

Google OAuth is optional. When the client ID or secret is blank, the portal's Google sign-in entry point reports that it is not configured.

1. In Google Cloud Console, configure the OAuth consent screen and create an OAuth client ID of type **Web application**. If the consent screen is still in testing mode, add the intended test accounts as test users; Google will block other accounts until the app's audience/publishing configuration permits them.
2. Add the exact production callback to **Authorized redirect URIs**:

   ```text
   https://my.oathost.com/auth/google/callback
   ```

   For a different deployment hostname, substitute that hostname exactly. It must match the portal's configured redirect URI, including HTTPS, path and trailing-slash behavior. Add any local/staging callback only to the corresponding separate OAuth client or explicitly configured test client.
3. Save the generated client ID and secret in the portal `.env`:

   ```dotenv
   GOOGLE_CLIENT_ID=<google-client-id>
   GOOGLE_CLIENT_SECRET=<google-client-secret>
   GOOGLE_REDIRECT_URI=https://my.oathost.com/auth/google/callback
   ```

4. Clear/rebuild Laravel's configuration cache and restart the queue worker as described in section 2.
5. Test **Continue with Google** over HTTPS. The portal requests `openid`, `profile`, and `email`, and only accepts a valid Google-verified email. Existing portal accounts can be linked by matching normalized email if the account is not linked to another Google ID. New Google users still need to complete portal account details and WHMCS provisioning before reaching customer pages.

If the redirect fails, compare the Google Console authorized redirect URI byte-for-byte with `GOOGLE_REDIRECT_URI`, confirm the client ID/secret are from the intended OAuth client, confirm the portal is served over HTTPS, and check Laravel logs for the exception class. Do not copy secrets into screenshots or logs.

## 6. First-deployment verification checklist

- [ ] WHMCS API role has only the required feature actions; API credential is separate from staff password and restricted by IP when possible.
- [ ] `.env` has the WHMCS system URL, API identifier/secret, and working mail transport; `WHMCS_SYNC_ENABLED=false` remains set for initial setup.
- [ ] Laravel config cache was cleared/rebuilt after `.env` changes; long-running queue workers were restarted.
- [ ] `portal:users:import-whmcs --dry-run` succeeds and counts were reviewed before invitations were sent.
- [ ] A test invitation arrives, the email code is delivered, and the customer can claim the account and set a password.
- [ ] WHMCS products, billing cycles, currencies, configurable options, payment methods, registrar modules and TLD prices are configured as needed.
- [ ] A provisioned test customer can load the expected `/store` catalog and domain choices.
- [ ] Google OAuth callback matches exactly and a test Google account with verified email can sign in.
- [ ] Queue and scheduler are healthy before enabling WHMCS reconciliation or installing/enabling production hooks.
