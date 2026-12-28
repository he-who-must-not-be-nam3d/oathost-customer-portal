<?php

namespace Tests\Feature;

use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationRequest;
use App\Integrations\WHMCS\Payments\DTOs\PaymentStatusRequest;
use App\Integrations\WHMCS\Payments\Enums\PaymentActionType;
use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\HttpPaymentAdapter;
use App\Integrations\WHMCS\Payments\PaymentAdapterContract;
use App\Integrations\WHMCS\Payments\PaymentAdapterException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentAdapterPhaseTest extends TestCase
{
    private const ADAPTER_URL = 'https://billing.example/whmcs/modules/addons/oathost_payment_adapter/api.php';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.adapter.url' => self::ADAPTER_URL,
            'payments.adapter.secret' => 'adapter-secret',
            'payments.adapter.allow_http' => false,
            'payments.adapter.connect_timeout' => 2,
            'payments.adapter.timeout' => 5,
        ]);
    }

    public function test_payment_adapter_contract_resolves_to_the_http_adapter(): void
    {
        $this->assertInstanceOf(HttpPaymentAdapter::class, app(PaymentAdapterContract::class));
    }

    public function test_initiation_sends_a_signed_request_and_returns_a_pending_redirect(): void
    {
        Http::fake([
            self::ADAPTER_URL => Http::response([
                'result' => 'success',
                'data' => [
                    'reference' => 'pay-ref-123',
                    'status' => 'pending',
                    'action' => [
                        'type' => 'redirect',
                        'url' => 'https://payments.example/checkout/abc',
                        'message' => 'Complete payment with the provider.',
                        'poll_after_seconds' => null,
                    ],
                    'message' => null,
                ],
            ]),
        ]);

        $result = app(PaymentAdapterContract::class)->initiate(new PaymentInitiationRequest(
            invoiceId: 4001,
            clientId: 1001,
            gateway: 'manual',
            returnUrl: 'https://portal.example/payments/return/4001',
            cancelUrl: 'https://portal.example/payments/cancel/4001',
            idempotencyKey: 'invoice-4001-attempt-1',
        ));

        $this->assertSame('pay-ref-123', $result->reference);
        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertSame(PaymentActionType::Redirect, $result->action->type);
        $this->assertSame('https://payments.example/checkout/abc', $result->action->url);
        $this->assertSame('Complete payment with the provider.', $result->action->message);

        Http::assertSent(function (Request $request): bool {
            $timestamp = $request->header('X-Oathost-Timestamp')[0] ?? '';
            $signature = $request->header('X-Oathost-Signature')[0] ?? '';
            $body = $request->body();
            $payload = json_decode($body, true);

            return $request->url() === self::ADAPTER_URL
                && $request->method() === 'POST'
                && $request->hasHeader('Content-Type', 'application/json')
                && ctype_digit($timestamp)
                && hash_hmac('sha256', $timestamp."\n".$body, 'adapter-secret') === $signature
                && $payload === [
                    'action' => 'initiate',
                    'invoice_id' => 4001,
                    'client_id' => 1001,
                    'gateway' => 'manual',
                    'return_url' => 'https://portal.example/payments/return/4001',
                    'cancel_url' => 'https://portal.example/payments/cancel/4001',
                    'idempotency_key' => 'invoice-4001-attempt-1',
                ];
        });

        Http::assertSentCount(1);
    }

    public function test_status_maps_the_adapter_response_and_sends_the_expected_payload(): void
    {
        Http::fake([
            self::ADAPTER_URL => Http::response([
                'result' => 'success',
                'data' => [
                    'reference' => 'pay-ref-123',
                    'status' => 'completed',
                    'message' => 'Payment confirmed by WHMCS.',
                ],
            ]),
        ]);

        $result = app(PaymentAdapterContract::class)->status(new PaymentStatusRequest(
            invoiceId: 4001,
            clientId: 1001,
            gateway: 'manual',
            reference: 'pay-ref-123',
        ));

        $this->assertSame('pay-ref-123', $result->reference);
        $this->assertSame(PaymentStatus::Completed, $result->status);
        $this->assertSame('Payment confirmed by WHMCS.', $result->message);

        Http::assertSent(fn (Request $request): bool => ($request->data()['action'] ?? null) === 'status'
            && ($request->data()['invoice_id'] ?? null) === 4001
            && ($request->data()['client_id'] ?? null) === 1001
            && ($request->data()['gateway'] ?? null) === 'manual'
            && ($request->data()['reference'] ?? null) === 'pay-ref-123');
    }

    public function test_invalid_adapter_status_is_rejected(): void
    {
        Http::fake([
            self::ADAPTER_URL => Http::response([
                'result' => 'success',
                'data' => [
                    'reference' => 'pay-ref-123',
                    'status' => 'unknown',
                    'message' => null,
                ],
            ]),
        ]);

        $this->expectException(PaymentAdapterException::class);
        $this->expectExceptionMessage('invalid payment status');

        app(PaymentAdapterContract::class)->status(new PaymentStatusRequest(
            invoiceId: 4001,
            clientId: 1001,
            gateway: 'manual',
            reference: 'pay-ref-123',
        ));
    }

    public function test_missing_and_plain_http_configuration_are_rejected_before_sending(): void
    {
        Http::fake();

        config([
            'payments.adapter.url' => '',
            'payments.adapter.secret' => '',
        ]);

        try {
            app(PaymentAdapterContract::class)->initiate($this->initiationRequest());

            $this->fail('An unconfigured payment adapter must not be contacted.');
        } catch (PaymentAdapterException $exception) {
            $this->assertSame('WHMCS payment adapter is not configured.', $exception->getMessage());
        }

        config([
            'payments.adapter.url' => 'http://billing.example/whmcs/modules/addons/oathost_payment_adapter/api.php',
            'payments.adapter.secret' => 'adapter-secret',
            'payments.adapter.allow_http' => false,
        ]);

        try {
            app(PaymentAdapterContract::class)->initiate($this->initiationRequest());

            $this->fail('A plain HTTP payment adapter endpoint must be rejected by default.');
        } catch (PaymentAdapterException $exception) {
            $this->assertSame('WHMCS payment adapter must use an HTTPS endpoint.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    private function initiationRequest(): PaymentInitiationRequest
    {
        return new PaymentInitiationRequest(
            invoiceId: 4001,
            clientId: 1001,
            gateway: 'manual',
            returnUrl: 'https://portal.example/payments/return/4001',
            cancelUrl: 'https://portal.example/payments/cancel/4001',
            idempotencyKey: 'invoice-4001-attempt-1',
        );
    }
}
