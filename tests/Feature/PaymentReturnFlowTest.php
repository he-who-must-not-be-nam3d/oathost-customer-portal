<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class PaymentReturnFlowTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

    private const INVOICE_ID = 4001;

    private const CLIENT_ID = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://whmcs.example',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.timeout' => 5,
            'whmcs.connect_timeout' => 2,
        ]);
    }

    public function test_guests_are_redirected_to_login_for_payment_return_routes(): void
    {
        $this->get('/payments/return/'.self::INVOICE_ID)->assertRedirect(route('login'));
        $this->get('/payments/cancel/'.self::INVOICE_ID)->assertRedirect(route('login'));
        $this->get('/payments/pending/'.self::INVOICE_ID)->assertRedirect(route('login'));
    }

    public function test_return_and_cancel_pages_report_pending_status_without_marking_the_invoice_paid(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $this->actingAs($user)
            ->get('/payments/return/'.self::INVOICE_ID)
            ->assertOk()
            ->assertSee('Payment returned')
            ->assertSee('Awaiting payment confirmation')
            ->assertSee('Invoice status changes only after the payment is confirmed.')
            ->assertSee('INV-2026-1041')
            ->assertSee('Overdue')
            ->assertSee('View payment options')
            ->assertDontSee('Payment confirmed');

        $this->actingAs($user)
            ->get('/payments/cancel/'.self::INVOICE_ID)
            ->assertOk()
            ->assertSee('Payment cancelled')
            ->assertSee('Payment not confirmed')
            ->assertSee('No payment is confirmed on this page.')
            ->assertSee('View payment options')
            ->assertDontSee('Payment confirmed');
    }

    public function test_paid_invoice_is_reported_as_confirmed_from_whmcs_state(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $this->actingAs($user)
            ->get('/payments/return/4005')
            ->assertOk()
            ->assertSee('Payment confirmed')
            ->assertSee('The confirmed payment has been applied to invoice INV-2026-1030.')
            ->assertDontSee('View payment options');
    }

    public function test_invoices_owned_by_another_customer_return_not_found(): void
    {
        $this->fakeWhmcsHttp();
        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        $this->actingAs($otherUser)
            ->get('/payments/return/'.self::INVOICE_ID)
            ->assertNotFound();
    }

    public function test_whmcs_outage_renders_unavailable_status(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response(['result' => 'error', 'message' => 'Unavailable'], 503),
        ]);

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $this->actingAs($user)
            ->get('/payments/cancel/'.self::INVOICE_ID)
            ->assertStatus(503)
            ->assertSee('Invoice temporarily unavailable');
    }
}
