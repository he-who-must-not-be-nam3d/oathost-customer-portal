<?php

namespace Tests\Feature;

use Oathost\WhmcsPaymentAdapter\Contracts\PaymentEnvironment;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackValidation;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationContext;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationResult;
use Oathost\WhmcsPaymentAdapter\DTO\InvoiceSummary;
use Oathost\WhmcsPaymentAdapter\DTO\PaymentAction;
use Oathost\WhmcsPaymentAdapter\DTO\StatusQueryContext;
use Oathost\WhmcsPaymentAdapter\DTO\StatusResult;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentActionType;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentStatus;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\Registry\GatewayAdapterRegistry;
use Oathost\WhmcsPaymentAdapter\Service\PaymentBridge;
use Oathost\WhmcsPaymentAdapter\Signature;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;
use Tests\Support\FakeGatewayAdapter;
use Tests\Support\FakeWhmcsPaymentEnvironment;
use Tests\TestCase;

class OathostPaymentAdapterPackageTest extends TestCase
{
    /** @var array<int, string> */
    private array $adapterDirectories = [];

    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('integrations/whmcs/oathost_payment_adapter/bootstrap.php');
        FakeGatewayAdapter::reset();
    }

    protected function tearDown(): void
    {
        FakeGatewayAdapter::reset();

        foreach ($this->adapterDirectories as $directory) {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($directory);
        }

        parent::tearDown();
    }

    public function test_signature_verification_and_gateway_url_policy(): void
    {
        $body = '{"action":"status","invoice_id":4001}';
        $timestamp = (string) time();
        $signature = Signature::sign($timestamp, $body, 'shared-secret');

        $this->assertTrue(Signature::verify($timestamp, $body, $signature, 'shared-secret', 300));
        $this->assertFalse(Signature::verify($timestamp, $body, $signature, 'wrong-secret', 300));
        $this->assertFalse(Signature::verify((string) (time() - 600), $body, $signature, 'shared-secret', 300));
        $this->assertFalse(Signature::verify($timestamp, $body.' ', $signature, 'shared-secret', 300));

        $this->assertTrue(UrlPolicy::isGatewaySlug('mpesa_ke'));
        $this->assertFalse(UrlPolicy::isGatewaySlug('../mpesa'));
        $this->assertSame('https://billing.example', UrlPolicy::normalizeBaseUrl('https://billing.example/', false));
        $this->assertNull(UrlPolicy::normalizeBaseUrl('http://billing.example', false));
        $this->assertSame('http://billing.example', UrlPolicy::normalizeBaseUrl('http://billing.example', true));
        $this->assertNull(UrlPolicy::normalizeBaseUrl('https://user:pass@billing.example', false));
    }

    public function test_registry_loads_gateway_adapters_from_slug_files_only(): void
    {
        $registry = $this->registry();

        $this->assertInstanceOf(FakeGatewayAdapter::class, $registry->find('fake'));
        $this->assertNull($registry->find('missing'));
        $this->assertNull($registry->find('../fake'));
    }

    public function test_initiation_uses_configured_gateway_and_the_whmcs_callback_url(): void
    {
        $environment = $this->environment();
        $capturedContext = null;
        $capturedConfiguration = null;

        FakeGatewayAdapter::$initiate = function (InitiationContext $context, array $configuration) use (&$capturedContext, &$capturedConfiguration): InitiationResult {
            $capturedContext = $context;
            $capturedConfiguration = $configuration;

            return new InitiationResult('fake-ref-1', PaymentStatus::Pending, PaymentAction::redirect('https://pay.example/checkout/1'));
        };

        $result = $this->bridge($environment)->initiate($this->initiationPayload());

        $this->assertSame('fake-ref-1', $result->reference);
        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertSame(PaymentActionType::Redirect, $result->action->type);
        $this->assertInstanceOf(InitiationContext::class, $capturedContext);
        $this->assertSame(4001, $capturedContext->invoiceId);
        $this->assertSame(1001, $capturedContext->clientId);
        $this->assertSame('19.95', $capturedContext->amount);
        $this->assertSame('USD', $capturedContext->currency);
        $this->assertSame('https://billing.example/whmcs/modules/addons/oathost_payment_adapter/callback.php?gateway=fake', $capturedContext->callbackUrl);
        $this->assertSame(['merchant_id' => 'demo'], $capturedConfiguration);
    }

    public function test_invoice_ownership_and_payability_are_enforced_before_calling_a_gateway(): void
    {
        $environment = $this->environment();
        $adapterConfigured = false;

        FakeGatewayAdapter::$initiate = function () use (&$adapterConfigured): InitiationResult {
            $adapterConfigured = true;

            return new InitiationResult('fake-ref-1', PaymentStatus::Pending, PaymentAction::redirect('https://pay.example/checkout/1'));
        };

        $payload = $this->initiationPayload();
        $payload['client_id'] = 1002;

        try {
            $this->bridge($environment)->initiate($payload);

            $this->fail('A foreign invoice must not be initiated.');
        } catch (PaymentException $exception) {
            $this->assertSame(404, $exception->status);
            $this->assertSame('Invoice not found.', $exception->getMessage());
        }

        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Cancelled', '19.95', 'USD', 'fake');

        try {
            $this->bridge($environment)->initiate($this->initiationPayload());

            $this->fail('A non-payable invoice must not be initiated.');
        } catch (PaymentException $exception) {
            $this->assertSame(409, $exception->status);
            $this->assertSame('This invoice cannot be paid.', $exception->getMessage());
        }

        $this->assertFalse($adapterConfigured);
    }

    public function test_whmcs_invoice_state_overrides_gateway_completion_claims(): void
    {
        $environment = $this->environment();
        $initiateCalls = 0;
        $statusCalls = 0;

        FakeGatewayAdapter::$initiate = function (InitiationContext $context, array $configuration) use (&$initiateCalls): InitiationResult {
            $initiateCalls++;

            return new InitiationResult('fake-ref-1', PaymentStatus::Completed, PaymentAction::none());
        };

        FakeGatewayAdapter::$queryStatus = function (StatusQueryContext $context, array $configuration) use (&$statusCalls): StatusResult {
            $statusCalls++;

            return new StatusResult('fake-ref-1', PaymentStatus::Completed);
        };

        $initiateResult = $this->bridge($environment)->initiate($this->initiationPayload());

        $this->assertSame(PaymentStatus::Pending, $initiateResult->status);
        $this->assertSame(PaymentActionType::AwaitCustomer, $initiateResult->action->type);
        $this->assertSame(1, $initiateCalls);

        $statusResult = $this->bridge($environment)->status($this->statusPayload());

        $this->assertSame(PaymentStatus::Pending, $statusResult->status);
        $this->assertSame('Awaiting payment confirmation.', $statusResult->message);
        $this->assertSame(1, $statusCalls);

        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Paid', '19.95', 'USD', 'fake');

        $paidInitiateResult = $this->bridge($environment)->initiate($this->initiationPayload());
        $paidStatusResult = $this->bridge($environment)->status($this->statusPayload());

        $this->assertSame(PaymentStatus::Completed, $paidInitiateResult->status);
        $this->assertSame(PaymentActionType::None, $paidInitiateResult->action->type);
        $this->assertSame(PaymentStatus::Completed, $paidStatusResult->status);
        $this->assertSame(1, $initiateCalls);
        $this->assertSame(1, $statusCalls);
    }

    public function test_callback_records_only_after_validation_and_skips_already_paid_invoices(): void
    {
        $environment = $this->environment();
        $recorded = [];
        $responseCalls = 0;

        FakeGatewayAdapter::$validateCallback = fn (CallbackRequest $request, array $configuration): CallbackValidation => CallbackValidation::record(
            invoiceId: 4001,
            clientId: null,
            transactionId: 'TX-100',
            amount: '19.95',
            fees: '0.00',
        );

        FakeGatewayAdapter::$recordPayment = function (CallbackValidation $payment, array $configuration) use (&$recorded): void {
            $recorded[] = [$payment, $configuration];
        };

        FakeGatewayAdapter::$callbackResponse = function (CallbackValidation $payment) use (&$responseCalls): CallbackResponse {
            $responseCalls++;

            return CallbackResponse::text('OK');
        };

        $request = new CallbackRequest(
            gateway: 'fake',
            method: 'POST',
            query: ['gateway' => 'fake'],
            headers: ['content-type' => 'application/json'],
            body: '{"status":"paid"}',
            post: [],
            clientIp: '203.0.113.5',
        );

        $response = $this->bridge($environment)->handleCallback($request);

        $this->assertSame(200, $response->status);
        $this->assertSame('OK', $response->body);
        $this->assertCount(1, $recorded);
        $this->assertSame(1001, $recorded[0][0]->clientId);
        $this->assertSame('TX-100', $recorded[0][0]->transactionId);
        $this->assertSame(['merchant_id' => 'demo'], $recorded[0][1]);
        $this->assertSame(1, $responseCalls);

        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Paid', '19.95', 'USD', 'fake');

        $this->bridge($environment)->handleCallback($request);

        $this->assertCount(1, $recorded);
        $this->assertSame(2, $responseCalls);
    }

    public function test_callback_rejects_mismatched_invoice_ownership_before_recording(): void
    {
        $environment = $this->environment();
        $recorded = false;

        FakeGatewayAdapter::$validateCallback = fn (CallbackRequest $request, array $configuration): CallbackValidation => CallbackValidation::record(4001, 1002, 'TX-100', '19.95', '0.00');
        FakeGatewayAdapter::$recordPayment = function (CallbackValidation $payment, array $configuration) use (&$recorded): void {
            $recorded = true;
        };
        FakeGatewayAdapter::$callbackResponse = fn (CallbackValidation $payment): CallbackResponse => CallbackResponse::text('OK');

        $request = new CallbackRequest('fake', 'POST', ['gateway' => 'fake'], [], '{}', [], '203.0.113.5');

        try {
            $this->bridge($environment)->handleCallback($request);

            $this->fail('A callback with a mismatched client must be rejected.');
        } catch (PaymentException $exception) {
            $this->assertSame(400, $exception->status);
            $this->assertSame('Invalid payment callback.', $exception->getMessage());
        }

        $this->assertFalse($recorded);
    }

    public function test_status_query_uses_adapter_only_for_outstanding_invoices(): void
    {
        $environment = $this->environment();
        $capturedContext = null;

        FakeGatewayAdapter::$queryStatus = function (StatusQueryContext $context, array $configuration) use (&$capturedContext): StatusResult {
            $capturedContext = $context;

            return new StatusResult('fake-ref-1', PaymentStatus::Pending, 'Awaiting payment confirmation.');
        };

        $result = $this->bridge($environment)->status($this->statusPayload());

        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertInstanceOf(StatusQueryContext::class, $capturedContext);
        $this->assertSame(4001, $capturedContext->invoiceId);
        $this->assertSame('fake-ref-1', $capturedContext->reference);

        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Cancelled', '19.95', 'USD', 'fake');

        $cancelled = $this->bridge($environment)->status($this->statusPayload());

        $this->assertSame(PaymentStatus::Cancelled, $cancelled->status);
    }

    public function test_bank_transfer_adapter_returns_await_customer_instructions_without_redirecting(): void
    {
        $environment = $this->environment();
        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Unpaid', '19.95', 'USD', 'banktransfer');
        $environment->gatewayConfigurations['banktransfer'] = [
            'name' => 'Bank Transfer',
            'instructions' => "Bank Name: Example Bank\r\nAccount Number: 123456\r\n\x00Use the invoice reference.",
        ];
        $payload = $this->initiationPayload();
        $payload['gateway'] = 'banktransfer';

        $registry = new GatewayAdapterRegistry(base_path('integrations/whmcs/oathost_payment_adapter/adapters'));

        $this->assertNotNull($registry->find('banktransfer'));

        $result = (new PaymentBridge($registry, $environment))->initiate($payload);

        $this->assertSame('banktransfer-4001', $result->reference);
        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertSame(PaymentActionType::AwaitCustomer, $result->action->type);
        $this->assertNull($result->action->url);
        $this->assertSame(60, $result->action->pollAfterSeconds);
        $this->assertStringContainsString("Bank Name: Example Bank\nAccount Number: 123456\nUse the invoice reference.", $result->action->message);
        $this->assertStringContainsString('Payment reference: banktransfer-4001.', $result->action->message);
        $this->assertStringNotContainsString("\r", $result->action->message);
        $this->assertStringNotContainsString("\x00", $result->action->message);
    }

    public function test_bank_transfer_adapter_falls_back_when_instructions_are_missing_or_oversized(): void
    {
        $environment = $this->environment();
        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Unpaid', '19.95', 'USD', 'banktransfer');
        $environment->gatewayConfigurations['banktransfer'] = ['name' => 'Bank Transfer'];
        $payload = $this->initiationPayload();
        $payload['gateway'] = 'banktransfer';
        $bridge = new PaymentBridge(
            new GatewayAdapterRegistry(base_path('integrations/whmcs/oathost_payment_adapter/adapters')),
            $environment,
        );

        $generic = $bridge->initiate($payload);

        $this->assertSame(PaymentStatus::Pending, $generic->status);
        $this->assertStringContainsString('invoice #4001 using payment reference banktransfer-4001.', $generic->action->message);
        $this->assertStringContainsString('confirmed after funds are received.', $generic->action->message);

        $environment->gatewayConfigurations['banktransfer']['instructions'] = str_repeat('A', 1200)."\nUse reference.";
        $long = $bridge->initiate($payload);

        $this->assertSame(PaymentStatus::Pending, $long->status);
        $this->assertLessThanOrEqual(500, strlen($long->action->message));
        $this->assertStringStartsWith("Bank transfer instructions:\n", $long->action->message);
        $this->assertStringEndsWith('Payment reference: banktransfer-4001. Your payment is confirmed after funds are received.', $long->action->message);
    }

    public function test_bank_transfer_adapter_rejects_callbacks_and_uses_whmcs_for_status(): void
    {
        $environment = $this->environment();
        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Unpaid', '19.95', 'USD', 'banktransfer');
        $environment->gatewayConfigurations['banktransfer'] = ['name' => 'Bank Transfer'];
        $bridge = new PaymentBridge(
            new GatewayAdapterRegistry(base_path('integrations/whmcs/oathost_payment_adapter/adapters')),
            $environment,
        );

        $callback = new CallbackRequest('banktransfer', 'POST', ['gateway' => 'banktransfer'], [], '{}', []);

        try {
            $bridge->handleCallback($callback);

            $this->fail('Bank transfer callbacks must be rejected.');
        } catch (PaymentException $exception) {
            $this->assertSame(400, $exception->status);
            $this->assertSame('Invalid payment callback.', $exception->getMessage());
        }

        $statusPayload = $this->statusPayload();
        $statusPayload['gateway'] = 'banktransfer';
        $statusPayload['reference'] = 'banktransfer-4001';

        $pending = $bridge->status($statusPayload);

        $this->assertSame(PaymentStatus::Pending, $pending->status);
        $this->assertSame('Awaiting payment confirmation.', $pending->message);

        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Paid', '19.95', 'USD', 'banktransfer');

        $this->assertSame(PaymentStatus::Completed, $bridge->status($statusPayload)->status);
    }

    private function environment(): FakeWhmcsPaymentEnvironment
    {
        $environment = new FakeWhmcsPaymentEnvironment;
        $environment->invoices[4001] = new InvoiceSummary(4001, 1001, 'Unpaid', '19.95', 'USD', 'fake');
        $environment->gatewayConfigurations['fake'] = ['merchant_id' => 'demo'];

        return $environment;
    }

    private function bridge(PaymentEnvironment $environment): PaymentBridge
    {
        return new PaymentBridge($this->registry(), $environment);
    }

    private function registry(): GatewayAdapterRegistry
    {
        $directory = sys_get_temp_dir().'/oathost-adapter-test-'.bin2hex(random_bytes(6));

        if (! mkdir($directory) && ! is_dir($directory)) {
            $this->fail('Could not create the test adapter directory.');
        }

        $this->adapterDirectories[] = $directory;
        file_put_contents($directory.'/fake.php', "<?php\n\nreturn new \\Tests\\Support\\FakeGatewayAdapter();\n");

        return new GatewayAdapterRegistry($directory);
    }

    /**
     * @return array<string, mixed>
     */
    private function initiationPayload(): array
    {
        return [
            'invoice_id' => 4001,
            'client_id' => 1001,
            'gateway' => 'fake',
            'return_url' => 'https://portal.example/payments/return/4001',
            'cancel_url' => 'https://portal.example/payments/cancel/4001',
            'idempotency_key' => 'invoice-4001-attempt-1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(): array
    {
        return [
            'invoice_id' => 4001,
            'client_id' => 1001,
            'gateway' => 'fake',
            'reference' => 'fake-ref-1',
        ];
    }
}
