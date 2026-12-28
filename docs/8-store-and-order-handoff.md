# 8. Store and order handoff

## What this area does

Displays the WHMCS product catalog and TLD pricing, lets the customer configure products and domains, validates a portal cart, and submits orders to WHMCS `AddOrder`. WHMCS remains the order/billing authority, performs provisioning after `AcceptOrder` on `order.paid`, and holds payment credentials; the portal never collects card details or copies the catalog/order ledger into its database.

## Routes

| Route | Name | Handler |
|---|---|---|
| `GET /order/domain` | `domain-order.show` | `OrderDomainController@show` |
| `POST /order/domain/check` | `domain-order.check` | `OrderDomainController@check` |
| `POST /order/domain/add` | `domain-order.add` | `OrderDomainController@addToCart` |
| `GET /store` | `store.index` | `StoreController@index` |
| `GET /store/{product}` | `store.show` | `StoreController@show` |
| `POST /cart/{product}` | `cart.store` | `CartController@store` (throttle 20/min) |
| `GET /cart` | `cart.index` | `CartController@index` |
| `PUT /cart/nameservers` | `cart.nameservers.update` | `CartController@updateNameservers` |
| `DELETE /cart/{line}` | `cart.destroy` | `CartController@destroy` (throttle 20/min) |
| `GET /checkout` | `checkout.show` | `CheckoutController@show` (throttle 30/min) |
| `POST /checkout` | `checkout.store` | `CheckoutController@store` (throttle 6/min) |

Domain search, store browsing, cart viewing/editing and checkout entry are public and session-backed. Placing an order requires a signed-in, verified, WHMCS-provisioned account. Store browsing is throttled 60/min; domain availability checks are throttled. The legacy `POST /store/{product}/review` route and `store.review` view were removed.

## Catalog and TLD pricing

`WhmcsStoreReader` wraps `GetProducts`, `GetTLDPricing` and `DomainWhois` through `WhmcsApiContract`, maps to `StoreProduct` and `TldPricing` DTOs, and caches catalog/TLD results using `WHMCS_STORE_CACHE_SECONDS` (minimum 30 seconds; default 300). Domain availability is checked through WHMCS when searched, added to cart, and again immediately before order creation. For hosting, a WHOIS-confirmed registered domain can be linked even when its TLD is not configured for registration or transfer. The portal uses only WHMCS's `available`/`unavailable` status; it leaves nameserver fields blank by default so WHMCS/registrar defaults apply.

- Cache keys include a version key `whmcs:store:cache-version`, allowing `WhmcsStoreReader::forgetCatalog()` to invalidate all product/TLD entries at once. TLD cache is scoped by client ID or WHMCS default currency for guests.
- `StoreController@index` gets `products()` and uses the signed-in customer's currency, or WHMCS's default TLD-pricing currency for a guest.
- `show` gets a single product by ID from the catalog. A remote/mapping failure renders `store.unavailable` 503; missing/excluded product is 404. It attempts TLD pricing and sets `domainPricingError` without failing the page.
- Product ownership is not customer-specific. Authenticated prices use the signed-in WHMCS customer's currency; guest prices use WHMCS's default currency response. Never show prices from a client-supplied client ID.
- `DomainWhois` returns a status plus raw WHOIS text. The portal uses the status for availability and does not parse the raw text to guess current nameservers.
- `WhmcsResponseMapper` preserves numeric config-option IDs, option type/choices (`{id,name}`) and numeric custom-field IDs so the store form submits exact WHMCS IDs.

## Store form, cart and validation

`StoreController@show` renders the product form: billing cycle, quantity, one required domain-name input, config option selects/text inputs and custom field textareas. Shared `hostingaccount` products use the WHMCS annual price for store display, cart, checkout and `AddOrder`; other product types retain their configured cycles. The domain field checks WHOIS asynchronously through `GET /store/domain-availability`: an available name selects one-year registration; an already-registered name is linked to hosting by default, with an optional transfer button when the TLD supports one-year transfer. Choosing transfer reveals the EPP/Auth code field. A registered external domain does not need to be registered or transferred by Oathost. The form posts to `cart.store`.

`StoreSelectionValidator` validates and normalizes every submission (and revalidates on cart/checkout):

- Product/cycle must exist in the current customer-currency price list. Shared `hostingaccount` products are forced to `annually` and must have WHMCS annual pricing; a client-submitted monthly cycle is ignored.
- `quantity` is 1–10; `domain_option` is `register`, `transfer`, or `owndomain`. Every hosting domain must pass hostname syntax and a recent WHMCS `DomainWhois` check. Registration/transfer additionally require a matching priced TLD and a one-year price; an existing external domain needs no local TLD price.
- EPP code is required only for transfers (max 255 chars) and is never flashed to old input (`dontFlash(['epp_code'])`); views never repopulate it.
- Config-option choices must match the option's allowed choice IDs; text options max 500 chars; required options and required custom fields are enforced; custom field values max 5000 chars. Unknown option/custom-field IDs are stripped, not passed to WHMCS.

`PortalCart` stores up to 20 validated line selections in the current Laravel session, each with a UUID `line_id`; guest cart items survive the normal registration/login session regeneration. It stores product IDs and normalized domain selections only, never prices. `CartController@store` requires a recent server-side WHOIS result from the async check and does not issue a duplicate WHOIS request at the Add to cart click. Checkout rechecks domain status before creating the order. `CartController@index` re-fetches/revalidates catalog/pricing data and displays per-line errors; shared-hosting lines always display the annual price even if a stale cart line had a monthly cycle. Removing a line deletes it by `line_id`.

Standalone registrations are fixed to one year. When `/order/domain` receives an available `domain_name` with `domain_type=register` from the Next.js storefront, Laravel trusts that prior search for the cart handoff, adds the domain using the one-year `GetTLDPricing` price, and redirects to the cart; checkout rechecks WHMCS availability before `AddOrder`. No registration-term form or second availability request is used on the cart-add handoff. Transfers use the separate `/order/domain?domain_type=transfer` flow, which asks for the existing domain and EPP/Auth code, checks transfer eligibility asynchronously, and uses the one-year WHMCS transfer term. EPP codes are not repopulated or shown in the cart. Optional custom nameservers are kept as one order-level set; WHMCS's `AddOrder` API applies `nameserver1`–`nameserver5` to every domain in that order. Leaving them blank omits those parameters and uses WHMCS/registrar defaults.

Standalone domain-only orders use a separate cart/checkout from hosting product lines. Hosting orders can include registration, transfer, or an externally registered `owndomain`; an `owndomain` gets attached to the hosting product without a domain registration charge. This separation keeps the `AddOrder` product arrays and domain-only arrays unambiguous.

## Checkout and order creation

`CheckoutController@show` loads currency, TLD pricing, products and active payment methods from WHMCS, revalidates every cart line and rejects empty carts, line errors or no active payment method (generic unavailable/error states). `store` repeats validation and calls `WhmcsOrderCreator::create($clientId, $paymentMethod, $lines, $nameservers)`.

Guests can review their cart. Selecting checkout sends them to registration; existing customers can switch to sign-in. The session cart is retained through authentication. New accounts must verify email, complete their customer details and finish queued WHMCS provisioning before checkout resumes. Already-provisioned users go directly to checkout and then to the portal invoice payment page after order creation.

`WhmcsOrderCreator` sends `AddOrder` with aligned per-line arrays: `pid` (int[]), `qty` (int[]), `domain` (string[]), `billingcycle` (string[]), `domaintype` (`register`/`transfer` or empty for an existing external domain), `regperiod` (int[]), `eppcode` (actual code only for transfers, empty otherwise), and `configoptions`/`customfields` arrays whose elements are base64-encoded serialized maps keyed by WHMCS ID. Shared hosting orders use the annual billing cycle. Domain-only lines omit product-specific arrays. It sets `noemail=true`, `noinvoiceemail=true`, adds order-level nameserver parameters only when the customer supplied custom values, and uses the first active gateway's module slug as `paymentmethod` (the customer still chooses a gateway on the portal invoice pay page). It validates a positive `orderid` and returns `CreatedOrder` with optional positive `invoiceId`.

On success the cart is cleared and the customer is redirected to the portal invoice pay route when `invoiceId` exists, otherwise the invoice list. On failure the cart remains, the error is logged with safe IDs/exception class and the customer sees a generic message. `AcceptOrder` is not called at checkout; WHMCS accepts the paid order when the verified `order.paid` event is processed (see Architecture/Integrations).

## Editing and adding features

- **Product fields/badges:** extend `StoreProduct` and mapper; WHMCS remains catalog authority.
- **Checkout options:** update `StoreSelectionValidator`, the store form, `WhmcsOrderCreator` mapping and tests together. Never accept price/amount, customer ID or payment credentials from the request.
- **Caching:** keep keys scoped by client/currency; call `forgetCatalog()` on catalog changes; never cache cart/checkout session data.
- **Currency:** derive authenticated pricing from `customerSummary`; guest prices use the default currency returned by `GetTLDPricing`. Shared `hostingaccount` purchase prices come from the WHMCS `annually` cycle; other product types use their configured price cycles.
- **Tax/promotions/premium domains:** these require explicit WHMCS API support; do not estimate from cached data. Basic TLD availability is checked through `DomainWhois`. Order acceptance/provisioning remains event-driven via `order.paid` + `WhmcsOrderAcceptor`, with retries through the queue.
- **Customer credential delivery:** WHMCS emails are suppressed; any future credential handoff must be designed without exposing WHMCS branding or storing service passwords in plaintext.

## Failure and security behavior

- On WHMCS catalog/pricing/payment-method failure show unavailable/error states; never invent products, prices or fallback currencies. Revalidate every line on cart/checkout because session state may be stale.
- Ownership is enforced with the authenticated `whmcs_customer_id`; order acceptance re-reads the owned order via `GetOrders` and requires `Pending` status.
- Tests: `tests/Feature/StoreBillingPhaseTest.php` and `tests/Support/FakesWhmcsHttp.php`; cover config option/custom field payload serialization, domain validation, EPP non-flashing, cart revalidation, empty/no-method checkout, order redirect/cart clear, `order.paid` acceptance and absence of WHMCS wording/links.

## Next.js marketing-site integration (documentation only)

The Next.js marketing website is a separate application and is not changed by this Laravel feature. Link its public navigation and calls to action to the Laravel portal's absolute HTTPS URLs:

- **Order a domain:** `https://my.oathost.com/order/domain`
- **Hosting plans:** `https://my.oathost.com/store`
- **Cart:** `https://my.oathost.com/cart`

Example Next.js links:

```tsx
const portal = process.env.NEXT_PUBLIC_CUSTOMER_PORTAL_URL ?? 'https://my.oathost.com';

<Link href={`${portal}/order/domain`}>Order a domain</Link>
<Link href={`${portal}/store`}>Browse hosting plans</Link>
<Link href={`${portal}/cart`}>View cart</Link>
```

Next.js integration steps:

1. Configure `NEXT_PUBLIC_CUSTOMER_PORTAL_URL=https://my.oathost.com` for each environment and use the domain above in the site navigation and relevant hosting/domain call-to-action buttons.
2. Link the **Domains** item to `/order/domain`, **Hosting** to `/store`, and **Cart** to `/cart`. Use full-page navigation to the portal origin.
3. Keep the Next.js `DomainSearch` flow: Next.js checks availability and displays the one-year quote; its **Add to Portal Cart** link sends the available domain to Laravel. Laravel adds the one-year registration directly to the guest cart and redirects to `/cart` without repeating the availability call at that handoff. Laravel rechecks availability before creating the WHMCS order. The GET handoff only mutates the session cart; it never creates an order or initiates payment.

   If the marketing site has another domain-search box, it can navigate to the same Laravel handoff rather than querying WHMCS from Next.js:

   ```tsx
   function orderDomain(domain: string) {
     const query = new URLSearchParams({ domain_name: domain, domain_type: 'register' });
     window.location.assign(`${portal}/order/domain?${query.toString()}`);
   }
   ```

   Laravel validates the query, applies the one-year term, and owns the cart/checkout session. The Next.js transfer CTA should link separately to `/order/domain?domain_type=transfer`; Laravel then collects the domain and EPP/Auth code and checks transfer eligibility asynchronously.
4. Let the Laravel checkout prompt guests to register/sign in, preserve their cart, finish account verification/WHMCS provisioning, and return them to checkout. The Next.js site does not need to implement account linking, cart storage, or payment initiation.
5. Do not iframe the portal, call WHMCS API endpoints from the browser, put WHMCS API credentials in Next.js environment variables, or make Next.js authoritative for cart prices. The portal uses host-only session cookies; full-page navigation is the supported integration. For a future embedded/JSON integration, first design a CSRF-protected, origin-restricted Laravel API and explicit cart/session contract; no such cross-origin API is part of the current implementation.
