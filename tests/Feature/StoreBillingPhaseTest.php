<?php

namespace Tests\Feature;

use App\Integrations\WHMCS\DTOs\ProductPrice;
use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class StoreBillingPhaseTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://billing.example/whmcs',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
        ]);
        Cache::flush();
    }

    public function test_store_cache_dtos_are_allowed_by_the_cache_serialization_policy(): void
    {
        $price = new ProductPrice('monthly', 'Monthly', '19.95', '0.00', 'USD', '$', 'USD');
        $product = new StoreProduct(11, 1, 'hostingaccount', 'Business Hosting', '', 'recurring', [
            'USD' => ['monthly' => $price],
        ], [], []);
        $tldPricing = new TldPricing('com', [1 => '14.95'], [1 => '14.95']);
        $allowedClasses = config('cache.serializable_classes');

        $restoredProduct = unserialize(serialize($product), ['allowed_classes' => $allowedClasses]);
        $restoredTldPricing = unserialize(serialize($tldPricing), ['allowed_classes' => $allowedClasses]);

        $this->assertInstanceOf(StoreProduct::class, $restoredProduct);
        $this->assertInstanceOf(ProductPrice::class, $restoredProduct->pricing['USD']['monthly']);
        $this->assertInstanceOf(TldPricing::class, $restoredTldPricing);
    }

    public function test_invoice_filter_requests_return_an_async_results_fragment(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get(route('billing.invoices.index'))
            ->assertOk()
            ->assertDontSee('Apply filters')
            ->assertSee('data-async-table-filter', false)
            ->assertSee('data-async-filter-field', false);

        $response = $this->actingAs($user)->getJson(route('billing.invoices.index', ['q' => 'INV-2026-1041']));

        $response->assertOk()->assertJsonStructure(['html']);
        $html = $response->json('html');

        $this->assertStringContainsString('INV-2026-1041', $html);
        $this->assertStringContainsString('Invoice', $html);
        $this->assertStringNotContainsString('<html', $html);
    }

    public function test_customer_can_configure_cart_checkout_and_access_owned_invoice_details(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/store')
            ->assertOk()
            ->assertSee('Business Hosting')
            ->assertSee('$19.95 USD')
            ->assertSee('WordPress Hosting')
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/store/11')
            ->assertOk()
            ->assertSee('Backups')
            ->assertSee('Website purpose')
            ->assertSee('Every hosting plan needs a domain')
            ->assertSee('data-domain-availability-form', false)
            ->assertDontSee('No domain')
            ->assertSee(route('cart.store', 11), false)
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->getJson(route('store.domain-availability', ['domain_name' => 'example.com']))
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('can_register', true);

        $this->actingAs($user)
            ->post('/cart/11', [
                'billing_cycle' => 'monthly',
                'quantity' => 1,
                'domain_option' => 'register',
                'domain_name' => 'example.com',
                'config_options' => [1 => '1'],
                'custom_fields' => [8 => 'Portfolio site'],
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get('/cart')
            ->assertOk()
            ->assertSee('Business Hosting')
            ->assertSee('example.com')
            ->assertSee('New registration')
            ->assertSee('Daily')
            ->assertSee('Portfolio site')
            ->assertSee(route('checkout.store'), false)
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/checkout')
            ->assertRedirect(route('cart.index'));

        $this->actingAs($user)
            ->post('/checkout')
            ->assertRedirect(route('billing.invoices.show', ['invoice' => 4007]))
            ->assertSessionHas('status');

        $this->assertFalse(session()->has('portal.cart.1001'));

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            if (($data['action'] ?? '') !== 'AddOrder') {
                return false;
            }

            $config = unserialize(base64_decode((string) $data['configoptions'][0]));
            $custom = unserialize(base64_decode((string) $data['customfields'][0]));

            return (int) $data['clientid'] === 1001
                && $data['paymentmethod'] === 'paypal'
                && $data['noemail'] === true
                && $data['noinvoiceemail'] === true
                && $data['pid'] === [11]
                && $data['qty'] === [1]
                && $data['domain'] === ['example.com']
                && $data['billingcycle'] === ['monthly']
                && $data['domaintype'] === ['register']
                && $data['regperiod'] === [1]
                && $data['eppcode'] === ['']
                && $config === [1 => '1']
                && $custom === [8 => 'Portfolio site'];
        });

        $this->actingAs($user)
            ->get('/invoices?q=INV-2026-1041&status=Overdue')
            ->assertOk()
            ->assertSee('INV-2026-1041')
            ->assertSee('Overdue');

        $this->actingAs($user)
            ->get('/invoices/4001')
            ->assertOk()
            ->assertSee('Invoice items')
            ->assertSee('Outstanding balance')
            ->assertSee('Business Hosting - Monthly')
            ->assertSee('Subtotal')
            ->assertSee('Print invoice')
            ->assertSee('Pay with M-Pesa')
            ->assertSee('Pay with Card')
            ->assertDontSee('Pay invoice')
            ->assertDontSee('Download invoice')
            ->assertSee(route('billing.invoices.pay.initiate', ['invoice' => 4001]), false)
            ->assertDontSee('viewinvoice.php', false)
            ->assertDontSee('dl.php', false)
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/invoices/4005')
            ->assertOk()
            ->assertSee('Paid')
            ->assertSee('Print invoice')
            ->assertDontSee('Pay invoice')
            ->assertDontSee('Download invoice')
            ->assertDontSee('Pay with M-Pesa')
            ->assertDontSee('Pay with Card')
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/invoices/4001/pay')
            ->assertOk()
            ->assertSee('Payment options')
            ->assertSee('PayPal')
            ->assertSee('Bank Transfer')
            ->assertSee('Available')
            ->assertSee(route('billing.invoices.download', 4001), false)
            ->assertDontSee('WHMCS')
            ->assertDontSee('viewinvoice.php', false);

        $this->actingAs($user)
            ->get('/invoices/4005/pay')
            ->assertOk()
            ->assertSee('does not have an outstanding balance')
            ->assertDontSee('Payment options')
            ->assertDontSee('WHMCS');

        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        $this->actingAs($otherUser)
            ->get('/invoices/4001')
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->get('/invoices/4001/pay')
            ->assertNotFound();
    }

    public function test_cart_validates_domain_configuration_and_keeps_transfer_codes_out_of_session_input(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->from('/store/11')
            ->post('/cart/11', [
                'billing_cycle' => 'monthly',
                'domain_option' => 'transfer',
                'domain_name' => 'example.com',
                'epp_code' => '',
            ])
            ->assertRedirect('/store/11')
            ->assertSessionHasErrors('epp_code');

        $this->assertArrayNotHasKey('epp_code', session()->getOldInput());

        $this->actingAs($user)
            ->from('/store/11')
            ->post('/cart/11', [
                'billing_cycle' => 'monthly',
                'domain_option' => 'register',
                'domain_name' => 'example.unsupported',
                'epp_code' => 'SECRET-EPP-CODE',
            ])
            ->assertRedirect('/store/11')
            ->assertSessionHasErrors('domain_name');

        $this->assertArrayNotHasKey('epp_code', session()->getOldInput());

        $this->actingAs($user)
            ->from('/store/11')
            ->post('/cart/11', [
                'billing_cycle' => 'monthly',
                'quantity' => 11,
                'domain_option' => 'none',
            ])
            ->assertRedirect('/store/11')
            ->assertSessionHasErrors('quantity');

        $this->actingAs($user)
            ->from('/store/11')
            ->post('/cart/11', [
                'billing_cycle' => 'monthly',
                'quantity' => 1,
                'domain_option' => 'register',
                'domain_name' => 'example.com',
                'config_options' => [1 => '999'],
            ])
            ->assertRedirect('/store/11')
            ->assertSessionHasErrors('config_options.1');

        $this->actingAs($user)
            ->getJson(route('store.domain-availability', ['domain_name' => 'taken.com']))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('can_transfer', true);

        $this->actingAs($user)
            ->from('/store/11')
            ->post('/cart/11', [
                'billing_cycle' => 'monthly',
                'quantity' => 1,
                'domain_option' => 'transfer',
                'domain_name' => 'taken.com',
                'epp_code' => 'SECRET-EPP-CODE',
                'config_options' => [1 => '2'],
                'custom_fields' => [8 => 'Migrating an existing site'],
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get('/cart')
            ->assertOk()
            ->assertSee('Transfer: taken.com')
            ->assertSee('Weekly')
            ->assertDontSee('SECRET-EPP-CODE');
    }

    public function test_cart_revalidates_product_selection_before_placing_an_order(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->withSession([
                'portal.cart.'.$user->id => [[
                    'line_id' => '11111111-1111-1111-1111-111111111111',
                    'product_id' => 11,
                    'billing_cycle' => 'monthly',
                    'quantity' => 1,
                    'domain_option' => 'register',
                    'domain_name' => 'not-a-domain',
                    'domain_type' => null,
                    'tld' => null,
                    'regperiod' => null,
                    'epp_code' => null,
                    'config_options' => [],
                    'custom_fields' => [],
                ]],
            ])
            ->get('/cart')
            ->assertOk()
            ->assertSee('Enter a valid domain name')
            ->assertDontSee('Continue to checkout');

        $this->actingAs($user)
            ->post('/checkout')
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('cart');

        Http::assertNotSent(fn ($request): bool => ($request->data()['action'] ?? '') === 'AddOrder');
    }

    public function test_guest_can_search_add_and_review_a_domain_before_being_asked_to_register_at_checkout(): void
    {
        $this->fakeWhmcsHttp();

        $this->get(route('domain-order.show'))
            ->assertOk()
            ->assertSee('Search domain availability')
            ->assertSee('Order a domain');

        $searchUrl = route('domain-order.show', [
            'domain_name' => 'fresh.example.com',
            'domain_type' => 'register',
        ]);

        $this->post(route('domain-order.check'), [
            'domain_name' => 'fresh.example.com',
            'domain_type' => 'register',
        ])->assertRedirect($searchUrl);

        $this->get($searchUrl)
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('status', 'fresh.example.com was added to your cart for 1 year.');

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('fresh.example.com')
            ->assertSee('Domain registration')
            ->assertSee("Leave all fields blank to use the provider's default nameservers.");

        $this->post(route('checkout.store'))
            ->assertRedirect(route('register'))
            ->assertSessionHas('portal.checkout.continue', true)
            ->assertSessionHas('portal.cart.lines');

        Http::assertSent(fn ($request): bool => ($request->data()['action'] ?? '') === 'DomainWhois'
            && ($request->data()['domain'] ?? '') === 'fresh.example.com');
        Http::assertSent(fn ($request): bool => ($request->data()['action'] ?? '') === 'GetTLDPricing'
            && ! array_key_exists('clientid', $request->data()));
    }

    public function test_provisioned_customer_can_checkout_domain_only_order_with_custom_nameservers(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get(route('domain-order.show', [
                'domain_name' => 'fresh.example.com',
                'domain_type' => 'register',
            ]))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('status', 'fresh.example.com was added to your cart for 1 year.');

        $this->actingAs($user)
            ->put(route('cart.nameservers.update'), [
                'ns1' => 'ns1.customer.example',
                'ns2' => 'ns2.customer.example',
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('fresh.example.com')
            ->assertSee('ns1.customer.example');

        $this->actingAs($user)
            ->post(route('checkout.store'))
            ->assertRedirect(route('billing.invoices.show', ['invoice' => 4007]));

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['action'] ?? '') === 'AddOrder'
                && ! array_key_exists('pid', $data)
                && $data['domain'] === ['fresh.example.com']
                && $data['domaintype'] === ['register']
                && $data['regperiod'] === [1]
                && $data['nameserver1'] === 'ns1.customer.example'
                && $data['nameserver2'] === 'ns2.customer.example'
                && $data['paymentmethod'] === 'paypal';
        });
    }

    public function test_domain_transfer_uses_a_separate_epp_form_and_fixed_one_year_term(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get(route('domain-order.show', ['domain_type' => 'transfer']))
            ->assertOk()
            ->assertSee('Transfer your domain')
            ->assertSee('Transfer authorization code')
            ->assertDontSee('Registration term');

        $this->actingAs($user)
            ->getJson(route('store.domain-availability', ['domain_name' => 'taken.com']))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('can_transfer', true);

        $this->actingAs($user)
            ->post(route('domain-order.add'), [
                'domain_name' => 'taken.com',
                'epp_code' => 'SECRET-TRANSFER-CODE',
            ])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Domain transfer')
            ->assertSee('1 year')
            ->assertDontSee('SECRET-TRANSFER-CODE');

        $this->actingAs($user)
            ->post(route('checkout.store'))
            ->assertRedirect(route('billing.invoices.show', ['invoice' => 4007]));

        Http::assertSent(fn ($request): bool => ($request->data()['action'] ?? '') === 'AddOrder'
            && ($request->data()['domain'] ?? null) === ['taken.com']
            && ($request->data()['domaintype'] ?? null) === ['transfer']
            && ($request->data()['regperiod'] ?? null) === [1]
            && ($request->data()['eppcode'] ?? null) === ['SECRET-TRANSFER-CODE']);
    }

    public function test_existing_customer_sign_in_resumes_the_guest_checkout(): void
    {
        $user = User::factory()->provisioned()->create(['email' => 'buyer@example.test']);
        $guestCart = [[
            'line_id' => '11111111-1111-1111-1111-111111111111',
            'type' => 'domain',
            'domain_name' => 'fresh.example.com',
            'domain_type' => 'register',
            'regperiod' => 1,
            'epp_code' => null,
        ]];

        $this->withSession([
            'portal.checkout.continue' => true,
            'portal.cart.lines' => $guestCart,
        ])->post(route('login.store'), [
            'email' => 'buyer@example.test',
            'password' => 'password',
        ])->assertRedirect(route('cart.index'))
            ->assertSessionHas('portal.cart.lines', $guestCart);
    }

    public function test_store_unavailable_state_returns_its_intended_service_unavailable_response(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);
        Cache::flush();
        Http::fake([
            '*' => Http::response(['result' => 'error', 'message' => 'Service unavailable'], 500),
        ]);

        $this->actingAs($user)
            ->get('/store/11')
            ->assertStatus(503)
            ->assertSee('The store is temporarily unavailable');

        $this->actingAs($user)
            ->post('/cart/11', ['billing_cycle' => 'monthly', 'domain_option' => 'none'])
            ->assertStatus(503)
            ->assertSee('The store is temporarily unavailable');
    }
}
