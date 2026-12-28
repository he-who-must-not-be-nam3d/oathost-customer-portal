<?php

namespace Tests\Feature;

use App\Integrations\WHMCS\Payments\DTOs\PaymentAction;
use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationRequest;
use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationResult;
use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\PaymentAdapterContract;
use App\Integrations\WHMCS\Payments\PaymentAdapterException;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class PaymentInitiationFlowTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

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

    public function test_pay_page_renders_active_methods_as_server_side_initiation_forms(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/invoices/4001/pay')
            ->assertOk()
            ->assertSee('Payment options')
            ->assertSee('Continue with PayPal')
            ->assertSee('Continue with Credit Card')
            ->assertSee('Continue with Bank Transfer')
            ->assertSee('name="gateway" value="paypal"', false)
            ->assertSee(route('billing.invoices.pay.initiate', ['invoice' => 4001]), false);
    }

    public function test_initiation_uses_authenticated_ownership_and_redirects_to_the_provider_url(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);
        $captured = null;

        $this->mockAdapter(
            new PaymentInitiationResult(
                reference: 'pay-ref-123',
                status: PaymentStatus::Pending,
                action: PaymentAction::redirect('https://payments.example/checkout/abc'),
                message: 'Complete payment with the provider.',
            ),
            function (PaymentInitiationRequest $request) use (&$captured): void {
                $captured = $request;
            },
        );

        $response = $this->actingAs($user)
            ->post('/invoices/4001/pay', [
                'gateway' => 'paypal',
                'invoice_id' => 9999,
                'client_id' => 9999,
                'return_url' => 'https://attacker.example/return',
                'cancel_url' => 'https://attacker.example/cancel',
                'idempotency_key' => 'attacker-key',
            ]);

        $response->assertRedirect('https://payments.example/checkout/abc');
        $response->assertSessionHas('payments.attempts', function (array $attempts) use ($user): bool {
            return ($attempts['4001']['reference'] ?? null) === 'pay-ref-123'
                && ($attempts['4001']['gateway'] ?? null) === 'paypal'
                && ($attempts['4001']['user_id'] ?? null) === $user->getKey();
        });

        $this->assertInstanceOf(PaymentInitiationRequest::class, $captured);
        $this->assertSame(4001, $captured->invoiceId);
        $this->assertSame(1001, $captured->clientId);
        $this->assertSame('paypal', $captured->gateway);
        $this->assertSame(route('payments.return', ['invoice' => 4001]), $captured->returnUrl);
        $this->assertSame(route('payments.cancel', ['invoice' => 4001]), $captured->cancelUrl);
        $this->assertNotSame('attacker-key', $captured->idempotencyKey);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $captured->idempotencyKey);
    }

    public function test_await_customer_response_redirects_to_a_non_confirming_pending_page(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->mockAdapter(new PaymentInitiationResult(
            reference: 'bank-ref-456',
            status: PaymentStatus::Pending,
            action: PaymentAction::awaitCustomer('Transfer the amount using the supplied bank instructions.', 15),
        ));

        $this->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'banktransfer'])
            ->assertRedirect(route('payments.pending', ['invoice' => 4001]));

        $this->actingAs($user)
            ->get('/payments/pending/4001')
            ->assertOk()
            ->assertSee('Payment pending')
            ->assertSee('Complete your payment')
            ->assertSee('Payment reference')
            ->assertSee('bank-ref-456')
            ->assertSee('Transfer the amount using the supplied bank instructions.')
            ->assertSee('You can refresh the status after about 15 seconds.')
            ->assertSee('Your payment is awaiting completion.')
            ->assertSee('Overdue')
            ->assertSee('Refresh status')
            ->assertSee('Choose payment method')
            ->assertDontSee('The confirmed payment has been applied');
    }

    public function test_pending_page_without_an_attempt_still_reports_only_whmcs_status(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/payments/pending/4001')
            ->assertOk()
            ->assertSee('Payment pending')
            ->assertSee('Complete your payment')
            ->assertSee('Your payment is awaiting completion.')
            ->assertSee('Overdue')
            ->assertSee('Refresh status')
            ->assertSee('Choose payment method')
            ->assertDontSee('Payment reference')
            ->assertDontSee('The confirmed payment has been applied');
    }

    public function test_adapter_message_is_escaped_on_the_pending_page(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->mockAdapter(new PaymentInitiationResult(
            reference: 'escaped-ref-1',
            status: PaymentStatus::Pending,
            action: PaymentAction::awaitCustomer('<script>alert("x")</script>Payment instructions.', 5),
        ));

        $this->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'paypal'])
            ->assertRedirect(route('payments.pending', ['invoice' => 4001]));

        $this->actingAs($user)
            ->get('/payments/pending/4001')
            ->assertOk()
            ->assertDontSee('<script>alert("x")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;Payment instructions.', false);
    }

    public function test_adapter_completion_claim_does_not_confirm_an_unpaid_invoice(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->mockAdapter(new PaymentInitiationResult(
            reference: 'instant-ref-789',
            status: PaymentStatus::Completed,
            action: PaymentAction::none(),
        ));

        $this->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'paypal'])
            ->assertRedirect(route('payments.return', ['invoice' => 4001]));

        $this->actingAs($user)
            ->get('/payments/return/4001')
            ->assertOk()
            ->assertSee('Payment returned')
            ->assertSee('Awaiting payment confirmation')
            ->assertSee('Your payment has not been confirmed yet.')
            ->assertDontSee('Payment confirmed')
            ->assertDontSee('The confirmed payment has been applied');
    }

    public function test_paid_foreign_non_outstanding_and_invalid_gateway_requests_do_not_contact_the_adapter(): void
    {
        $this->fakeWhmcsHttp();
        $this->adapterMustNotBeCalled();

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->post('/invoices/4005/pay', ['gateway' => 'paypal'])
            ->assertRedirect(route('billing.invoices.pay', ['invoice' => 4005]))
            ->assertSessionHasErrors('gateway');

        $this->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'stripe'])
            ->assertRedirect(route('billing.invoices.pay', ['invoice' => 4001]))
            ->assertSessionHasErrors('gateway');

        $this->from('/invoices/4001/pay')
            ->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'Invalid Gateway!'])
            ->assertRedirect(route('billing.invoices.pay', ['invoice' => 4001]))
            ->assertSessionHasErrors('gateway');

        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        $this->actingAs($otherUser)
            ->post('/invoices/4001/pay', ['gateway' => 'paypal'])
            ->assertNotFound();
    }

    public function test_adapter_failure_is_reported_generically_without_confirming_or_storing_an_attempt(): void
    {
        $this->fakeWhmcsHttp();
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $adapter = Mockery::mock(PaymentAdapterContract::class);
        $adapter->shouldReceive('initiate')
            ->once()
            ->andThrow(PaymentAdapterException::requestFailed('initiate', 503));
        $adapter->shouldNotReceive('status');
        $this->app->instance(PaymentAdapterContract::class, $adapter);

        $response = $this->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'paypal']);

        $response->assertRedirect(route('billing.invoices.pay', ['invoice' => 4001]));
        $response->assertSessionHasErrors('gateway');
        $response->assertSessionMissing('payments.attempts');

        $message = (string) session('errors')->first('gateway');
        $this->assertSame('Payment could not be started right now. Please try again later.', $message);
        $this->assertStringNotContainsString('503', $message);
    }

    public function test_guest_and_incomplete_accounts_are_blocked_before_payment_initiation(): void
    {
        $this->fakeWhmcsHttp();
        $this->adapterMustNotBeCalled();

        $this->post('/invoices/4001/pay', ['gateway' => 'paypal'])
            ->assertRedirect(route('login'));

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/invoices/4001/pay', ['gateway' => 'paypal'])
            ->assertRedirect(route('account.details.edit'));
    }

    private function mockAdapter(PaymentInitiationResult $result, ?Closure $capture = null): void
    {
        $adapter = Mockery::mock(PaymentAdapterContract::class);
        $adapter->shouldReceive('initiate')
            ->once()
            ->withArgs(function (PaymentInitiationRequest $request) use ($capture): bool {
                if ($capture !== null) {
                    $capture($request);
                }

                return true;
            })
            ->andReturn($result);
        $adapter->shouldNotReceive('status');

        $this->app->instance(PaymentAdapterContract::class, $adapter);
    }

    private function adapterMustNotBeCalled(): void
    {
        $adapter = Mockery::mock(PaymentAdapterContract::class);
        $adapter->shouldNotReceive('initiate');
        $adapter->shouldNotReceive('status');

        $this->app->instance(PaymentAdapterContract::class, $adapter);
    }
}
