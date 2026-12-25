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

    public function test_customer_can_review_whmcs_products_and_access_owned_invoice_details(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/store')
            ->assertOk()
            ->assertSee('Business Hosting')
            ->assertSee('$19.95 USD')
            ->assertSee('WordPress Hosting');

        $this->actingAs($user)
            ->get('/store/11')
            ->assertOk()
            ->assertSee('Backups')
            ->assertSee('Website purpose')
            ->assertSee('Register a new domain');

        $this->actingAs($user)
            ->post('/store/11/review', [
                'billing_cycle' => 'monthly',
                'domain_option' => 'register',
                'sld' => 'example',
                'tld' => '.com',
            ])
            ->assertOk()
            ->assertSee('Review before checkout')
            ->assertSee('example.com')
            ->assertSee('billing.example/whmcs/cart.php?a=add', false)
            ->assertSee('domainoption=register', false)
            ->assertSee('billingcycle=monthly', false);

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
            ->assertSee('Pay invoice')
            ->assertSee('Download invoice')
            ->assertSee(route('billing.invoices.pay', 4001), false)
            ->assertSee(route('billing.invoices.download', 4001), false)
            ->assertDontSee('viewinvoice.php', false)
            ->assertDontSee('dl.php', false)
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/invoices/4005')
            ->assertOk()
            ->assertSee('Paid')
            ->assertSee('Download invoice')
            ->assertDontSee('Pay invoice')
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
            ->assertSee('The WHMCS store is temporarily unavailable');

        $this->actingAs($user)
            ->post('/store/11/review', ['billing_cycle' => 'monthly'])
            ->assertStatus(503)
            ->assertSee('The WHMCS store is temporarily unavailable');
    }
}
