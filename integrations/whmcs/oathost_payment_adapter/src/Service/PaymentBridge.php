<?php

namespace Oathost\WhmcsPaymentAdapter\Service;

use InvalidArgumentException;
use Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter;
use Oathost\WhmcsPaymentAdapter\Contracts\PaymentEnvironment;
use Oathost\WhmcsPaymentAdapter\Contracts\StatusQueryAdapter;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackValidation;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationContext;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationResult;
use Oathost\WhmcsPaymentAdapter\DTO\InvoiceSummary;
use Oathost\WhmcsPaymentAdapter\DTO\PaymentAction;
use Oathost\WhmcsPaymentAdapter\DTO\StatusQueryContext;
use Oathost\WhmcsPaymentAdapter\DTO\StatusResult;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentStatus;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\Registry\GatewayAdapterRegistry;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;
use Throwable;

final class PaymentBridge
{
    public function __construct(
        private GatewayAdapterRegistry $registry,
        private PaymentEnvironment $environment,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function initiate(array $payload): InitiationResult
    {
        $data = $this->parseInitiationPayload($payload);
        $invoice = $this->ownedInvoice($data['invoice_id'], $data['client_id']);

        if ($invoice->isPaid()) {
            return new InitiationResult($this->paidReference($invoice->id), PaymentStatus::Completed, PaymentAction::none());
        }

        if (! $invoice->canInitiate()) {
            throw PaymentException::invoiceNotPayable();
        }

        $adapter = $this->registry->find($data['gateway']);

        if ($adapter === null) {
            throw PaymentException::unsupportedGateway();
        }

        $configuration = $this->environment->gatewayConfiguration($data['gateway']);

        if ($configuration === null) {
            throw PaymentException::gatewayUnavailable();
        }

        $callbackUrl = $this->environment->callbackUrl($data['gateway']);

        try {
            $context = new InitiationContext(
                invoiceId: $invoice->id,
                clientId: $invoice->clientId,
                gateway: $data['gateway'],
                amount: $invoice->total,
                currency: $invoice->currency,
                invoiceStatus: $invoice->status,
                returnUrl: $data['return_url'],
                cancelUrl: $data['cancel_url'],
                callbackUrl: $callbackUrl,
                idempotencyKey: $data['idempotency_key'],
                phone: $data['phone'],
                channels: $data['channels'],
            );
        } catch (InvalidArgumentException $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        try {
            $result = $adapter->initiate($context, $configuration);
        } catch (PaymentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if ($result->status === PaymentStatus::Completed) {
            return new InitiationResult(
                $result->reference,
                PaymentStatus::Pending,
                PaymentAction::awaitCustomer($result->message ?: 'Awaiting payment confirmation.', 5),
            );
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function status(array $payload): StatusResult
    {
        $data = $this->parseStatusPayload($payload);
        $invoice = $this->ownedInvoice($data['invoice_id'], $data['client_id']);

        if ($invoice->isPaid()) {
            return new StatusResult($data['reference'], PaymentStatus::Completed);
        }

        $invoiceStatus = strtolower($invoice->status);

        if ($invoiceStatus === 'cancelled') {
            return new StatusResult($data['reference'], PaymentStatus::Cancelled);
        }

        if ($invoiceStatus === 'refunded') {
            return new StatusResult($data['reference'], PaymentStatus::Failed, 'The payment was refunded.');
        }

        $adapter = $this->registry->find($data['gateway']);
        $configuration = $adapter === null ? null : $this->environment->gatewayConfiguration($data['gateway']);

        if (! $adapter instanceof StatusQueryAdapter || $configuration === null) {
            return new StatusResult($data['reference'], PaymentStatus::Pending, 'Awaiting payment confirmation.');
        }

        try {
            $context = new StatusQueryContext(
                invoiceId: $invoice->id,
                clientId: $invoice->clientId,
                gateway: $data['gateway'],
                reference: $data['reference'],
            );
        } catch (InvalidArgumentException $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        try {
            $result = $adapter->queryStatus($context, $configuration);
        } catch (PaymentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if ($result->reference !== $data['reference']) {
            throw PaymentException::gatewayFailure();
        }

        if ($result->status === PaymentStatus::Completed) {
            return new StatusResult($data['reference'], PaymentStatus::Pending, 'Awaiting payment confirmation.');
        }

        return new StatusResult($data['reference'], $result->status, $result->message);
    }

    public function handleCallback(CallbackRequest $request): CallbackResponse
    {
        $adapter = $this->registry->find($request->gateway);

        if ($adapter === null) {
            throw PaymentException::callbackRejected();
        }

        $configuration = $this->environment->gatewayConfiguration($request->gateway);

        if ($configuration === null) {
            throw PaymentException::callbackRejected();
        }

        try {
            $validation = $adapter->validateCallback($request, $configuration);
        } catch (PaymentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! $validation->shouldRecord) {
            return $this->callbackResponse($adapter, $validation);
        }

        $invoice = $this->environment->invoice($validation->invoiceId);

        if ($invoice === null || ($validation->clientId !== null && $validation->clientId !== $invoice->clientId)) {
            throw PaymentException::callbackRejected();
        }

        $validation = $validation->withResolvedClientId($invoice->clientId);

        if ($invoice->isPaid()) {
            return $this->callbackResponse($adapter, $validation);
        }

        if (! $invoice->isOutstanding()) {
            throw PaymentException::callbackRejected();
        }

        try {
            $adapter->recordPayment($validation, $configuration);
        } catch (PaymentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        return $this->callbackResponse($adapter, $validation);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{invoice_id: int, client_id: int, gateway: string, return_url: string, cancel_url: string, idempotency_key: string, phone: ?string, channels: array<int, string>}
     */
    private function parseInitiationPayload(array $payload): array
    {
        $expectedKeys = ['invoice_id', 'client_id', 'gateway', 'return_url', 'cancel_url', 'idempotency_key'];
        $optionalKeys = ['phone', 'channels'];

        if (array_diff(array_keys($payload), [...$expectedKeys, ...$optionalKeys]) !== []) {
            throw PaymentException::invalidRequest();
        }

        $invoiceId = $payload['invoice_id'] ?? null;
        $clientId = $payload['client_id'] ?? null;
        $gateway = $payload['gateway'] ?? null;
        $returnUrl = $payload['return_url'] ?? null;
        $cancelUrl = $payload['cancel_url'] ?? null;
        $idempotencyKey = $payload['idempotency_key'] ?? null;
        $phone = $payload['phone'] ?? null;
        $channels = $payload['channels'] ?? [];

        if (
            ! is_int($invoiceId)
            || $invoiceId <= 0
            || ! is_int($clientId)
            || $clientId <= 0
            || ! is_string($gateway)
            || ! UrlPolicy::isGatewaySlug($gateway)
            || ! is_string($returnUrl)
            || ! UrlPolicy::isHttpUrl($returnUrl)
            || ! is_string($cancelUrl)
            || ! UrlPolicy::isHttpUrl($cancelUrl)
            || ! is_string($idempotencyKey)
            || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $idempotencyKey)
            || ($phone !== null && (! is_string($phone) || ! preg_match('/^\+?[0-9\s\-()]{7,40}$/', trim($phone))))
            || ! is_array($channels)
            || ! array_is_list($channels)
            || count($channels) > 10
        ) {
            throw PaymentException::invalidRequest();
        }

        foreach ($channels as $channel) {
            if (! is_string($channel) || preg_match('/^[a-z][a-z0-9_]{0,31}$/', $channel) !== 1) {
                throw PaymentException::invalidRequest();
            }
        }

        return [
            'invoice_id' => $invoiceId,
            'client_id' => $clientId,
            'gateway' => $gateway,
            'return_url' => $returnUrl,
            'cancel_url' => $cancelUrl,
            'idempotency_key' => $idempotencyKey,
            'phone' => is_string($phone) ? trim($phone) : null,
            'channels' => $channels,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{invoice_id: int, client_id: int, gateway: string, reference: string}
     */
    private function parseStatusPayload(array $payload): array
    {
        $this->assertExactKeys($payload, ['invoice_id', 'client_id', 'gateway', 'reference']);

        $invoiceId = $payload['invoice_id'] ?? null;
        $clientId = $payload['client_id'] ?? null;
        $gateway = $payload['gateway'] ?? null;
        $reference = $payload['reference'] ?? null;

        if (
            ! is_int($invoiceId)
            || $invoiceId <= 0
            || ! is_int($clientId)
            || $clientId <= 0
            || ! is_string($gateway)
            || ! UrlPolicy::isGatewaySlug($gateway)
            || ! is_string($reference)
            || $reference === ''
            || strlen($reference) > 191
            || preg_match('/[\x00-\x1F\x7F]/', $reference)
        ) {
            throw PaymentException::invalidRequest();
        }

        return [
            'invoice_id' => $invoiceId,
            'client_id' => $clientId,
            'gateway' => $gateway,
            'reference' => $reference,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $expectedKeys
     */
    private function assertExactKeys(array $payload, array $expectedKeys): void
    {
        if (count($payload) !== count($expectedKeys) || array_diff(array_keys($payload), $expectedKeys) !== []) {
            throw PaymentException::invalidRequest();
        }
    }

    private function ownedInvoice(int $invoiceId, int $clientId): InvoiceSummary
    {
        $invoice = $this->environment->invoice($invoiceId);

        if ($invoice === null || $invoice->clientId !== $clientId) {
            throw PaymentException::invoiceNotFound();
        }

        return $invoice;
    }

    private function paidReference(int $invoiceId): string
    {
        return 'invoice-'.$invoiceId.'-paid';
    }

    private function callbackResponse(GatewayAdapter $adapter, CallbackValidation $validation): CallbackResponse
    {
        try {
            return $adapter->callbackResponse($validation);
        } catch (PaymentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }
    }
}
