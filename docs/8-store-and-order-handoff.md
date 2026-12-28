# 8. Store and order handoff

## What this area does

Displays the WHMCS product catalog and TLD pricing, lets the customer configure products and domains, validates a portal cart, and submits orders to WHMCS `AddOrder`. WHMCS remains the order/billing authority, performs provisioning after `AcceptOrder` on `order.paid`, and holds payment credentials; the portal never collects card details or copies the catalog/order ledger into its database.

## Routes

| Route | Name | Handler |
|---|---|---|
| `GET /store` | `store.index` | `StoreController@index` |
| `GET /store/{product}` | `store.show` | `StoreController@show` |
| `POST /cart/{product}` | `cart.store` | `CartController@store` (throttle 20/min) |
| `GET /cart` | `cart.index` | `CartController@index` |
| `DELETE /cart/{line}` | `cart.destroy` | `CartController@destroy` (throttle 20/min) |
| `GET /checkout` | `checkout.show` | `CheckoutController@show` (throttle 30/min) |
| `POST /checkout` | `checkout.store` | `CheckoutController@store` (throttle 6/min) |

All require provisioned portal auth. Store browsing is throttled 60/min. The legacy `POST /store/{product}/review` route and `store.review` view were removed.

## Catalog and TLD pricing

`WhmcsStoreReader` wraps `GetProducts` and `GetTLDPricing` through `WhmcsApiContract`, maps to `StoreProduct` and `TldPricing` DTOs, and caches catalog/TLD results using `WHMCS_STORE_CACHE_SECONDS` (minimum 30 seconds; default 300).

- Cache keys include a version key `whmcs:store:cache-version`, allowing `WhmcsStoreReader::forgetCatalog()` to invalidate all product/TLD entries at once. TLD cache is scoped by client ID because WHMCS pricing can be customer/currency specific.
- `StoreController@index` gets `products()`, the customer's currency from `WhmcsDashboardReader::customerSummary`, and renders with `loadError` on failure.
- `show` gets a single product by ID from the catalog. A remote/mapping failure renders `store.unavailable` 503; missing/excluded product is 404. It attempts TLD pricing and sets `domainPricingError` without failing the page.
- Product ownership is not customer-specific, but the controller always uses the authenticated customer for currency/pricing. Never show prices from a client-supplied client ID.
- `WhmcsResponseMapper` preserves numeric config-option IDs, option type/choices (`{id,name}`) and numeric custom-field IDs so the store form submits exact WHMCS IDs.

## Store form, cart and validation

`StoreController@show` renders the full product form: billing cycle, quantity, domain option (`none`, `register`, `transfer` where supported by TLD pricing), domain name, EPP password, config option selects/text inputs and custom field textareas. The form posts to `cart.store`.

`StoreSelectionValidator` validates and normalizes every submission (and revalidates on cart/checkout):

- Product/cycle must exist in the current customer-currency price list.
- `quantity` is 1–10; `domain_option` is allowlisted; domain names use hostname rules and the matching TLD (longest suffix) must be priced and support register/transfer.
- EPP code is required only for transfers (max 255 chars) and is never flashed to old input (`dontFlash(['epp_code'])`); views never repopulate it.
- Config-option choices must match the option's allowed choice IDs; text options max 500 chars; required options and required custom fields are enforced; custom field values max 5000 chars. Unknown option/custom-field IDs are stripped, not passed to WHMCS.

`PortalCart` stores up to 20 validated line selections in `portal.cart.<userId>` in the session, each with a UUID `line_id`; it stores product IDs and normalized selections only, never prices. `CartController@index` re-fetches/revalidates each line from live catalog data and displays per-line errors; checkout is only offered when all lines are valid. Removing a line deletes it by `line_id`.

## Checkout and order creation

`CheckoutController@show` loads currency, TLD pricing, products and active payment methods from WHMCS, revalidates every cart line and rejects empty carts, line errors or no active payment method (generic unavailable/error states). `store` repeats validation and calls `WhmcsOrderCreator::create($clientId, $paymentMethod, $lines)`.

`WhmcsOrderCreator` sends `AddOrder` with aligned per-line arrays: `pid` (int[]), `qty` (int[]), `domain` (string[]), `billingcycle` (string[]), `domaintype` (`register`/`transfer` or empty), `regperiod` (int[]), `eppcode` (actual code only for transfers, empty otherwise), and `configoptions`/`customfields` arrays whose elements are base64-encoded serialized maps keyed by WHMCS ID. It sets `noemail=true`, `noinvoiceemail=true` and uses the first active gateway's module slug as `paymentmethod` (the customer still chooses a gateway on the portal invoice pay page). It validates a positive `orderid` and returns `CreatedOrder` with optional positive `invoiceId`.

On success the cart is cleared and the customer is redirected to the portal invoice pay route when `invoiceId` exists, otherwise the invoice list. On failure the cart remains, the error is logged with safe IDs/exception class and the customer sees a generic message. `AcceptOrder` is not called at checkout; WHMCS accepts the paid order when the verified `order.paid` event is processed (see Architecture/Integrations).

## Editing and adding features

- **Product fields/badges:** extend `StoreProduct` and mapper; WHMCS remains catalog authority.
- **Checkout options:** update `StoreSelectionValidator`, the store form, `WhmcsOrderCreator` mapping and tests together. Never accept price/amount, customer ID or payment credentials from the request.
- **Caching:** keep keys scoped by client/currency; call `forgetCatalog()` on catalog changes; never cache cart/checkout session data.
- **Currency:** always derive from `customerSummary`; prices come from `pricesFor($currencyCode)`.
- **Tax/promotions/availability lookup:** would need explicit WHMCS API extensions; do not estimate from cached data. Order acceptance/provisioning remains event-driven via `order.paid` + `WhmcsOrderAcceptor`, with retries through the queue.
- **Customer credential delivery:** WHMCS emails are suppressed; any future credential handoff must be designed without exposing WHMCS branding or storing service passwords in plaintext.

## Failure and security behavior

- On WHMCS catalog/pricing/payment-method failure show unavailable/error states; never invent products, prices or fallback currencies. Revalidate every line on cart/checkout because session state may be stale.
- Ownership is enforced with the authenticated `whmcs_customer_id`; order acceptance re-reads the owned order via `GetOrders` and requires `Pending` status.
- Tests: `tests/Feature/StoreBillingPhaseTest.php` and `tests/Support/FakesWhmcsHttp.php`; cover config option/custom field payload serialization, domain validation, EPP non-flashing, cart revalidation, empty/no-method checkout, order redirect/cart clear, `order.paid` acceptance and absence of WHMCS wording/links.
