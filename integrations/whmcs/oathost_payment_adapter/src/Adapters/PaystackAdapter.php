<?php

namespace Oathost\WhmcsPaymentAdapter\Adapters;

use Closure;
use Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter;
use Oathost\WhmcsPaymentAdapter\Contracts\StatusQueryAdapter;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackValidation;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationContext;
use Oathost\WhmcsPaymentAdapter\DTO\InitiationResult;
use Oathost\WhmcsPaymentAdapter\DTO\PaymentAction;
use Oathost\WhmcsPaymentAdapter\DTO\StatusQueryContext;
use Oathost\WhmcsPaymentAdapter\DTO\StatusResult;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentStatus;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;
use Throwable;

final class PaystackAdapter implements GatewayAdapter, StatusQueryAdapter
{
    private const GATEWAY = 'paystack';

    /** @var array<string, int> */
    private const CURRENCY_DECIMALS = [
        'NGN' => 2,
        'USD' => 2,
        'GHS' => 2,
        'ZAR' => 2,
        'EGP' => 2,
        'KES' => 2,
        'XOF' => 2,
        'RWF' => 2,
    ];

    /** @var array<int, string> */
    private const WHOLE_UNIT_CURRENCIES = ['XOF', 'RWF'];

    private Closure $localApi;

    private ?string $browserReturnUrl = null;

    private bool $webhookRequest = false;

    public function __construct(
        private PaystackClient $client = new PaystackClient,
        ?callable $localApi = null,
    ) {
        $this->localApi = $localApi === null
            ? static function (string $action, array $parameters): mixed {
                if (! function_exists('localAPI')) {
                    return null;
                }

                return localAPI($action, $parameters);
            }
        : Closure::fromCallable($localApi);
    }

    public function initiate(InitiationContext $context, array $configuration): InitiationResult
    {
        $this->assertGateway($context->gateway);
        $secretKey = $this->secretKey($configuration);
        $currency = strtoupper($context->currency);
        $amount = $this->toMinorUnits($context->amount, $currency);
        $client = $this->whmcsCall('GetClientsDetails', ['clientid' => $context->clientId]);
        $clientDetails = is_array($client['client'] ?? null) ? $client['client'] : $client;
        $email = is_string($clientDetails['email'] ?? null) ? trim($clientDetails['email']) : '';

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw PaymentException::gatewayFailure();
        }

        $reference = $context->invoiceId.'-'.substr(hash('sha256', $context->idempotencyKey), 0, 24);

        $payload = [
            'amount' => $amount,
            'currency' => $currency,
            'email' => $email,
            'reference' => $reference,
            'callback_url' => $context->callbackUrl,
            'metadata' => [
                'invoice_id' => $context->invoiceId,
                'client_id' => $context->clientId,
                'return_url' => $context->returnUrl,
                'cancel_url' => $context->cancelUrl,
            ],
        ];

        if ($context->channels !== []) {
            $payload['channels'] = array_values($context->channels);
        }

        $response = $this->client->request('POST', '/transaction/initialize', $secretKey, $payload);

        $authorizationUrl = is_string($response['authorization_url'] ?? null)
            ? trim($response['authorization_url'])
            : '';

        if (! $this->isPaystackCheckoutUrl($authorizationUrl)) {
            throw PaymentException::gatewayFailure();
        }

        return new InitiationResult(
            $reference,
            PaymentStatus::Pending,
            PaymentAction::redirect($authorizationUrl, 'Continue to Paystack to complete your payment.'),
        );
    }

    public function validateCallback(CallbackRequest $request, array $configuration): CallbackValidation
    {
        $this->assertGateway($request->gateway);
        $secretKey = $this->secretKey($configuration);
        $this->browserReturnUrl = null;
        $this->webhookRequest = $request->method === 'POST';

        if ($request->method === 'POST') {
            $this->assertWebhookSignature($request, $secretKey);

            try {
                $payload = json_decode($request->body, true, 32, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                throw PaymentException::callbackRejected();
            }

            if (! is_array($payload) || ! is_string($payload['event'] ?? null)) {
                throw PaymentException::callbackRejected();
            }

            if ($payload['event'] !== 'charge.success') {
                return CallbackValidation::ignore();
            }

            $eventData = $payload['data'] ?? null;
            $reference = is_array($eventData) && is_string($eventData['reference'] ?? null)
                ? trim($eventData['reference'])
                : '';

            if ($reference === '') {
                throw PaymentException::callbackRejected();
            }

            if (! preg_match('/^[1-9]\d{0,11}-[a-f0-9]{24}$/i', $reference)) {
                return CallbackValidation::ignore();
            }
        } elseif ($request->method === 'GET') {
            $reference = $this->queryReference($request);
        } else {
            throw PaymentException::callbackRejected();
        }

        $invoiceId = $this->invoiceIdFromReference($reference);
        $transaction = $this->client->request(
            'GET',
            '/transaction/verify/'.rawurlencode($reference),
            $secretKey,
        );
        $verifiedReference = is_string($transaction['reference'] ?? null) ? trim($transaction['reference']) : '';

        if ($verifiedReference !== $reference) {
            throw PaymentException::callbackRejected();
        }

        $metadata = $this->metadata($transaction['metadata'] ?? null);
        $metadataInvoiceId = filter_var($metadata['invoice_id'] ?? null, FILTER_VALIDATE_INT);

        if ($metadataInvoiceId !== $invoiceId) {
            throw PaymentException::callbackRejected();
        }

        $invoice = $this->invoice($invoiceId);
        $metadataClientId = filter_var($metadata['client_id'] ?? null, FILTER_VALIDATE_INT);

        if ($metadataClientId === false || $metadataClientId !== $invoice['client_id']) {
            throw PaymentException::callbackRejected();
        }

        $returnUrl = is_string($metadata['return_url'] ?? null) ? $metadata['return_url'] : '';
        $cancelUrl = is_string($metadata['cancel_url'] ?? null) ? $metadata['cancel_url'] : '';

        if (! UrlPolicy::isHttpUrl($returnUrl) || ! UrlPolicy::isHttpUrl($cancelUrl)) {
            throw PaymentException::callbackRejected();
        }

        $this->browserReturnUrl = $returnUrl;

        $status = strtolower(is_string($transaction['status'] ?? null) ? $transaction['status'] : '');

        if ($status !== 'success') {
            if (! $this->webhookRequest) {
                $this->browserReturnUrl = $cancelUrl;
            }

            return CallbackValidation::ignore();
        }

        $currency = strtoupper(is_string($transaction['currency'] ?? null) ? $transaction['currency'] : '');

        if ($currency !== $invoice['currency']) {
            throw PaymentException::callbackRejected();
        }

        $requestedAmount = $this->positiveInteger($transaction['requested_amount'] ?? null);
        $chargedAmount = $this->positiveInteger($transaction['amount'] ?? null);
        $paidAmount = $requestedAmount ?? $chargedAmount;

        if ($paidAmount === null || $paidAmount !== $this->toMinorUnits($invoice['total'], $currency)) {
            throw PaymentException::callbackRejected();
        }

        $feeMinor = $this->nonNegativeInteger($transaction['fees'] ?? 0);

        return CallbackValidation::record(
            invoiceId: $invoiceId,
            clientId: $invoice['client_id'],
            transactionId: $reference,
            amount: $this->fromMinorUnits($paidAmount, $currency),
            fees: $this->fromMinorUnits($feeMinor, $currency),
        );
    }

    public function recordPayment(CallbackValidation $payment, array $configuration): void
    {
        if (! $payment->shouldRecord || $payment->invoiceId === null || $payment->transactionId === null || $payment->amount === null) {
            throw PaymentException::callbackRejected();
        }

        $existing = $this->existingTransaction($payment->transactionId);

        if ($existing !== null) {
            if ($this->matchesExistingPayment($existing, $payment)) {
                return;
            }

            throw PaymentException::callbackRejected();
        }

        $invoice = $this->invoice($payment->invoiceId);

        if (
            ! in_array(strtolower($invoice['status']), ['unpaid', 'overdue', 'payment pending'], true)
            || $this->toMinorUnits($payment->amount, $invoice['currency']) !== $this->toMinorUnits($invoice['total'], $invoice['currency'])
        ) {
            throw PaymentException::callbackRejected();
        }

        $parameters = [
            'invoiceid' => $payment->invoiceId,
            'transid' => $payment->transactionId,
            'gateway' => self::GATEWAY,
            'date' => date('Y-m-d H:i:s'),
            'amount' => $payment->amount,
            'fees' => $payment->fees ?? '0',
            'noemail' => true,
        ];

        $response = ($this->localApi)('AddInvoicePayment', $parameters);

        if (is_array($response) && ($response['result'] ?? null) === 'success') {
            return;
        }

        $existing = $this->existingTransaction($payment->transactionId);

        if ($existing !== null && $this->matchesExistingPayment($existing, $payment)) {
            return;
        }

        throw PaymentException::gatewayFailure();
    }

    public function callbackResponse(CallbackValidation $payment): CallbackResponse
    {
        $redirectUrl = $this->browserReturnUrl;
        $this->browserReturnUrl = null;

        if (! $this->webhookRequest && $redirectUrl !== null && UrlPolicy::isHttpUrl($redirectUrl)) {
            return CallbackResponse::text('Payment status updated. Redirecting to the portal.', 302, ['Location' => $redirectUrl]);
        }

        return CallbackResponse::text('OK');
    }

    public function queryStatus(StatusQueryContext $context, array $configuration): StatusResult
    {
        $this->assertGateway($context->gateway);
        $invoiceId = $this->invoiceIdFromReference($context->reference);

        if ($invoiceId !== $context->invoiceId) {
            throw PaymentException::gatewayFailure();
        }

        $transaction = $this->client->request(
            'GET',
            '/transaction/verify/'.rawurlencode($context->reference),
            $this->secretKey($configuration),
        );

        if (($transaction['reference'] ?? null) !== $context->reference) {
            throw PaymentException::gatewayFailure();
        }

        $metadata = $this->metadata($transaction['metadata'] ?? null);

        if ((int) ($metadata['invoice_id'] ?? 0) !== $context->invoiceId || (int) ($metadata['client_id'] ?? 0) !== $context->clientId) {
            throw PaymentException::gatewayFailure();
        }

        $status = strtolower(is_string($transaction['status'] ?? null) ? $transaction['status'] : '');

        if ($status === 'success') {
            $invoice = $this->invoice($context->invoiceId);
            $currency = strtoupper(is_string($transaction['currency'] ?? null) ? $transaction['currency'] : '');
            $requestedAmount = $this->positiveInteger($transaction['requested_amount'] ?? null);
            $chargedAmount = $this->positiveInteger($transaction['amount'] ?? null);

            if (
                $currency !== $invoice['currency']
                || ($requestedAmount ?? $chargedAmount) !== $this->toMinorUnits($invoice['total'], $currency)
            ) {
                throw PaymentException::gatewayFailure();
            }
        }

        $paymentStatus = match ($status) {
            'success' => PaymentStatus::Completed,
            'failed', 'reversed' => PaymentStatus::Failed,
            'abandoned' => PaymentStatus::Cancelled,
            default => PaymentStatus::Pending,
        };

        return new StatusResult($context->reference, $paymentStatus);
    }

    private function assertGateway(string $gateway): void
    {
        if ($gateway !== self::GATEWAY) {
            throw PaymentException::unsupportedGateway();
        }
    }

    /** @param array<string, mixed> $configuration */
    private function secretKey(array $configuration): string
    {
        $testMode = in_array(strtolower((string) ($configuration['testMode'] ?? '')), ['on', 'yes', 'true', '1'], true);
        $keyName = $testMode ? 'testSecretKey' : 'liveSecretKey';
        $secretKey = is_string($configuration[$keyName] ?? null) ? trim($configuration[$keyName]) : '';
        $expectedPrefix = $testMode ? 'sk_test_' : 'sk_live_';

        if ($secretKey === '' || ! str_starts_with($secretKey, $expectedPrefix)) {
            throw PaymentException::gatewayUnavailable();
        }

        return $secretKey;
    }

    private function assertWebhookSignature(CallbackRequest $request, string $secretKey): void
    {
        $signature = trim((string) $request->header('x-paystack-signature'));

        if (! preg_match('/^[a-f0-9]{128}$/i', $signature)) {
            throw PaymentException::callbackRejected();
        }

        $expected = hash_hmac('sha512', $request->body, $secretKey);

        if (! hash_equals($expected, strtolower($signature))) {
            throw PaymentException::callbackRejected();
        }
    }

    private function queryReference(CallbackRequest $request): string
    {
        $reference = $request->query['reference'] ?? $request->query['trxref'] ?? null;
        $trxref = $request->query['trxref'] ?? null;

        if (! is_string($reference) || ($trxref !== null && (! is_string($trxref) || $trxref !== $reference))) {
            throw PaymentException::callbackRejected();
        }

        return trim($reference);
    }

    private function invoiceIdFromReference(string $reference): int
    {
        if (! preg_match('/^([1-9]\d{0,11})-[a-f0-9]{24}$/i', $reference, $matches)) {
            throw PaymentException::callbackRejected();
        }

        return (int) $matches[1];
    }

    /** @return array<string, mixed> */
    private function metadata(mixed $metadata): array
    {
        if (is_string($metadata)) {
            try {
                $metadata = json_decode($metadata, true, 16, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                return [];
            }
        }

        return is_array($metadata) ? $metadata : [];
    }

    /** @return array{id: int, client_id: int, status: string, total: string, currency: string} */
    private function invoice(int $invoiceId): array
    {
        $response = $this->whmcsCall('GetInvoice', ['invoiceid' => $invoiceId]);
        $responseInvoiceId = filter_var($response['invoiceid'] ?? null, FILTER_VALIDATE_INT);
        $clientId = filter_var($response['userid'] ?? null, FILTER_VALIDATE_INT);
        $status = trim(is_string($response['status'] ?? null) ? $response['status'] : '');
        $total = trim(is_string($response['total'] ?? null) ? $response['total'] : '');
        $currency = strtoupper(trim(is_string($response['currencycode'] ?? null) ? $response['currencycode'] : ''));

        if ($currency === '' && $clientId !== false && $clientId > 0) {
            $clientResponse = $this->whmcsCall('GetClientsDetails', ['clientid' => $clientId]);
            $clientDetails = is_array($clientResponse['client'] ?? null) ? $clientResponse['client'] : $clientResponse;
            $currency = strtoupper(trim(is_string($clientDetails['currency_code'] ?? null) ? $clientDetails['currency_code'] : ''));
        }

        if (
            $responseInvoiceId !== $invoiceId
            || $clientId === false
            || $clientId <= 0
            || $status === ''
            || ! preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,8})?$/', $total)
            || ! isset(self::CURRENCY_DECIMALS[$currency])
        ) {
            throw PaymentException::callbackRejected();
        }

        return [
            'id' => $responseInvoiceId,
            'client_id' => $clientId,
            'status' => $status,
            'total' => $total,
            'currency' => $currency,
        ];
    }

    /** @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function whmcsCall(string $action, array $parameters): array
    {
        try {
            $response = ($this->localApi)($action, $parameters);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ($response['result'] ?? null) !== 'success') {
            throw PaymentException::gatewayFailure();
        }

        return $response;
    }

    /** @return array<string, mixed>|null */
    private function existingTransaction(string $transactionId): ?array
    {
        $response = $this->whmcsCall('GetTransactions', ['transid' => $transactionId]);
        $transactions = $response['transactions']['transaction'] ?? [];

        if (is_array($transactions) && isset($transactions['transid'])) {
            $transactions = [$transactions];
        }

        if (! is_array($transactions)) {
            return null;
        }

        foreach ($transactions as $transaction) {
            if (is_array($transaction) && ($transaction['transid'] ?? null) === $transactionId) {
                return $transaction;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $transaction */
    private function matchesExistingPayment(array $transaction, CallbackValidation $payment): bool
    {
        if (
            $payment->invoiceId === null
            || $payment->amount === null
            || (int) ($transaction['invoiceid'] ?? 0) !== $payment->invoiceId
            || strtolower((string) ($transaction['gateway'] ?? '')) !== self::GATEWAY
        ) {
            return false;
        }

        $invoice = $this->invoice($payment->invoiceId);
        $recordedAmount = is_string($transaction['amountin'] ?? null) ? $transaction['amountin'] : '';
        $recordedFees = is_string($transaction['fees'] ?? null) ? $transaction['fees'] : '0';

        try {
            return $this->toMinorUnits($recordedAmount, $invoice['currency']) === $this->toMinorUnits($payment->amount, $invoice['currency'])
                && $this->toMinorUnits($recordedFees, $invoice['currency'], true) === $this->toMinorUnits($payment->fees ?? '0', $invoice['currency'], true);
        } catch (PaymentException) {
            return false;
        }
    }

    private function toMinorUnits(string $amount, string $currency, bool $allowZero = false): int
    {
        $currency = strtoupper($currency);
        $decimals = self::CURRENCY_DECIMALS[$currency] ?? null;

        if ($decimals === null || ! preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,8})?$/', $amount)) {
            throw PaymentException::gatewayUnavailable();
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        if (in_array($currency, self::WHOLE_UNIT_CURRENCIES, true) && trim($fraction, '0') !== '') {
            throw PaymentException::gatewayUnavailable();
        }

        $fraction = str_pad($fraction, $decimals, '0');

        if (strlen($fraction) > $decimals && trim(substr($fraction, $decimals), '0') !== '') {
            throw PaymentException::gatewayUnavailable();
        }

        $fraction = substr($fraction, 0, $decimals);

        $minor = ltrim($whole.$fraction, '0');

        if ($minor === '' && $allowZero) {
            return 0;
        }

        if ($minor === '' || strlen($minor) > 15) {
            throw PaymentException::gatewayUnavailable();
        }

        return (int) $minor;
    }

    private function fromMinorUnits(int $amount, string $currency): string
    {
        $decimals = self::CURRENCY_DECIMALS[strtoupper($currency)] ?? null;

        if ($decimals === null || $amount < 0) {
            throw PaymentException::gatewayFailure();
        }

        if ($decimals === 0) {
            return (string) $amount;
        }

        $whole = intdiv($amount, 10 ** $decimals);
        $fraction = str_pad((string) ($amount % (10 ** $decimals)), $decimals, '0', STR_PAD_LEFT);

        return $whole.'.'.$fraction;
    }

    private function positiveInteger(mixed $value): ?int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT);

        return $validated !== false && $validated > 0 ? $validated : null;
    }

    private function nonNegativeInteger(mixed $value): int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT);

        if ($validated === false || $validated < 0) {
            throw PaymentException::callbackRejected();
        }

        return $validated;
    }

    private function isPaystackCheckoutUrl(string $url): bool
    {
        if (! UrlPolicy::isHttpUrl($url)) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === 'checkout.paystack.com'
            && (! isset($parts['port']) || $parts['port'] === 443);
    }
}
