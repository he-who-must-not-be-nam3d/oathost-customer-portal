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

final class MpesaAdapter implements GatewayAdapter, StatusQueryAdapter
{
    private const GATEWAY = 'mpesa';

    private const AMOUNT_PATTERN = '/^(?:0|[1-9]\d{0,11})(?:\.\d{1,8})?$/';

    private const REFERENCE_PATTERN = '/^[a-f0-9]{32}$/';

    private const ACTIVE_ATTEMPT_STATUSES = ['initiating', 'pending', 'uncertain'];

    private Closure $localApi;

    private ?int $callbackAttemptId = null;

    private string $callbackMessage = 'Payment processed';

    public function __construct(
        private MpesaClient $client = new MpesaClient,
        private MpesaAttemptStore $attempts = new MpesaAttemptStore,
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

        if (strtoupper($context->currency) !== 'KES') {
            throw PaymentException::gatewayUnavailable();
        }

        $configuration = $this->initiateConfiguration($configuration);
        $client = $this->clientDetails($context->clientId);
        $country = strtoupper(trim((string) ($client['country'] ?? '')));

        if (! in_array($country, ['KE', 'KENYA'], true)) {
            throw PaymentException::gatewayUnavailable();
        }

        $requestedPhone = trim((string) ($context->phone ?? ''));
        $phone = $this->normalizePhone($requestedPhone !== '' ? $requestedPhone : (string) ($client['phonenumber'] ?? ''));
        $amount = $this->payableAmount($context);
        $reference = bin2hex(random_bytes(16));

        try {
            $created = $this->attempts->createIfNoActive(
                invoiceId: $context->invoiceId,
                clientId: $context->clientId,
                reference: $reference,
                accountType: $configuration['account_type'],
                phone: $phone,
                amount: number_format($amount, 2, '.', ''),
            );
        } catch (Throwable $exception) {
            try {
                $activeAttempt = $this->attempts->findActive($context->invoiceId);
            } catch (Throwable) {
                $activeAttempt = null;
            }

            if ($activeAttempt !== null) {
                return $this->activeAttemptResult($activeAttempt);
            }

            throw PaymentException::gatewayFailure($exception);
        }

        if (! $created['created']) {
            if ($created['attempt'] === null) {
                throw PaymentException::invoiceNotPayable();
            }

            return $this->activeAttemptResult($created['attempt']);
        }

        $attemptId = (int) ($created['attempt']['id'] ?? 0);

        if ($attemptId <= 0) {
            throw PaymentException::gatewayFailure();
        }

        $callbackUrl = $this->callbackUrl($context->callbackUrl, $configuration['callback_token']);
        $timestamp = date('YmdHis');
        $password = base64_encode($configuration['business_shortcode'].$configuration['passkey'].$timestamp);
        $payload = [
            'BusinessShortCode' => $configuration['business_shortcode'],
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => $configuration['account_type'] === 'till' ? 'CustomerBuyGoodsOnline' : 'CustomerPayBillOnline',
            'Amount' => $amount,
            'PartyA' => $phone,
            'PartyB' => $configuration['shortcode'],
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl,
            'AccountReference' => 'OATH'.$context->invoiceId,
            'TransactionDesc' => 'Oathost invoice '.$context->invoiceId,
        ];

        try {
            $token = $this->client->token(
                $configuration['environment'],
                $configuration['consumer_key'],
                $configuration['consumer_secret'],
            );
        } catch (Throwable $exception) {
            if ($exception instanceof PaymentException && $exception->status === 429) {
                $this->markAttempt($attemptId, 'failed', 'Daraja rate-limited the authentication request.');

                throw $exception;
            }

            $this->markAttempt($attemptId, 'failed', 'Could not authenticate with Daraja.');

            throw PaymentException::gatewayFailure($exception);
        }

        try {
            $response = $this->client->stkPush($configuration['environment'], $token, $payload);
        } catch (Throwable) {
            $this->markAttempt($attemptId, 'uncertain', 'The STK Push request outcome could not be confirmed.');

            return $this->uncertainResult($reference);
        }

        $data = $response['data'];
        $httpStatus = $response['status'];
        $responseCode = is_array($data) ? trim((string) ($data['ResponseCode'] ?? '')) : '';
        $checkoutRequestId = is_array($data) ? trim((string) ($data['CheckoutRequestID'] ?? '')) : '';

        if ($httpStatus === 429) {
            $this->markAttempt($attemptId, 'failed', 'Daraja rate-limited the STK Push request.');

            throw PaymentException::rateLimited();
        }

        if ($httpStatus >= 500 || $data === null) {
            $merchantRequestId = is_array($data) && is_string($data['MerchantRequestID'] ?? null)
                ? trim($data['MerchantRequestID'])
                : null;

            if ($checkoutRequestId !== '') {
                try {
                    $this->attempts->updateIdentifiers(
                        $attemptId,
                        $checkoutRequestId,
                        $merchantRequestId === '' ? null : $merchantRequestId,
                        'uncertain',
                    );
                } catch (Throwable) {
                    $this->markAttempt($attemptId, 'uncertain', 'Daraja returned an unconfirmed STK Push response.');
                }
            } else {
                $this->markAttempt($attemptId, 'uncertain', 'Daraja returned an unconfirmed STK Push response.');
            }

            return $this->uncertainResult($reference);
        }

        if ($httpStatus < 200 || $httpStatus >= 300 || $responseCode !== '0' || $checkoutRequestId === '') {
            $description = is_array($data)
                ? trim((string) ($data['ResponseDescription'] ?? $data['errorMessage'] ?? $data['ResponseDesc'] ?? ''))
                : '';
            $rateLimited = $httpStatus === 429 || str_contains(strtolower($description), 'too many request');

            $this->markAttempt(
                $attemptId,
                'failed',
                $rateLimited
                    ? 'Daraja rate-limited the STK Push request.'
                    : ($description === '' ? 'Daraja rejected the STK Push request.' : $description),
            );

            if ($rateLimited) {
                throw PaymentException::rateLimited();
            }

            throw PaymentException::gatewayFailure();
        }

        $merchantRequestId = is_array($data) && is_string($data['MerchantRequestID'] ?? null)
            ? trim($data['MerchantRequestID'])
            : null;

        try {
            $this->attempts->updateIdentifiers(
                $attemptId,
                $checkoutRequestId,
                $merchantRequestId === '' ? null : $merchantRequestId,
            );
        } catch (Throwable) {
            $this->markAttempt($attemptId, 'uncertain', 'The STK Push was accepted but the payment reference could not be saved.');

            return $this->uncertainResult($reference);
        }

        return $this->awaitResult(
            $reference,
            'An M-Pesa payment request has been sent to your phone. Enter your M-PESA PIN to complete payment.',
            5,
        );
    }

    public function validateCallback(CallbackRequest $request, array $configuration): CallbackValidation
    {
        $this->assertGateway($request->gateway);
        $expectedToken = $this->callbackToken($configuration);
        $this->callbackAttemptId = null;
        $this->callbackMessage = 'Payment not completed';

        if ($request->method !== 'POST') {
            throw PaymentException::callbackRejected();
        }

        $providedToken = $request->query['token'] ?? null;

        if (! is_string($providedToken) || ! hash_equals($expectedToken, trim($providedToken))) {
            throw PaymentException::callbackRejected();
        }

        try {
            $payload = json_decode($request->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw PaymentException::callbackRejected();
        }

        $callback = is_array($payload) ? ($payload['Body']['stkCallback'] ?? null) : null;

        if (! is_array($callback)) {
            throw PaymentException::callbackRejected();
        }

        $checkoutRequestId = is_string($callback['CheckoutRequestID'] ?? null)
            ? trim($callback['CheckoutRequestID'])
            : '';

        if ($checkoutRequestId === '' || strlen($checkoutRequestId) > 100) {
            throw PaymentException::callbackRejected();
        }

        try {
            $attempt = $this->attempts->findByCheckoutRequestIdWithRetry($checkoutRequestId);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if ($attempt === null) {
            throw PaymentException::callbackRejected();
        }

        $attemptId = (int) ($attempt['id'] ?? 0);
        $status = strtolower((string) ($attempt['status'] ?? ''));

        if ($attemptId <= 0) {
            throw PaymentException::callbackRejected();
        }

        if (in_array($status, ['paid', 'processing', 'failed', 'review'], true)) {
            $this->callbackMessage = 'Already processed or under review';

            return CallbackValidation::ignore();
        }

        if (! in_array($status, self::ACTIVE_ATTEMPT_STATUSES, true)) {
            throw PaymentException::callbackRejected();
        }

        if (trim((string) ($callback['ResultCode'] ?? '')) !== '0') {
            $description = trim((string) ($callback['ResultDesc'] ?? 'Payment failed'));
            $this->markAttempt($attemptId, 'failed', $description === '' ? 'Payment failed' : $description);
            $this->callbackMessage = 'Payment not completed';

            return CallbackValidation::ignore();
        }

        $metadata = [];
        $items = $callback['CallbackMetadata']['Item'] ?? [];

        if (is_array($items)) {
            foreach ($items as $item) {
                if (is_array($item) && is_string($item['Name'] ?? null)) {
                    $metadata[$item['Name']] = $item['Value'] ?? null;
                }
            }
        }

        $receipt = strtoupper(trim((string) ($metadata['MpesaReceiptNumber'] ?? '')));
        $paid = is_numeric($metadata['Amount'] ?? null) ? (float) $metadata['Amount'] : 0.0;
        $expectedAmount = (float) ($attempt['amount'] ?? 0);

        if (
            $receipt === ''
            || strlen($receipt) > 40
            || preg_match('/[\x00-\x1F\x7F]/', $receipt)
            || $paid <= 0
            || abs($paid - $expectedAmount) > 0.001
        ) {
            $this->markReview($attemptId, 'Callback receipt or amount mismatch; manual reconciliation required.');

            return CallbackValidation::ignore();
        }

        $invoiceId = (int) ($attempt['invoice_id'] ?? 0);
        $clientId = (int) ($attempt['client_id'] ?? 0);

        if ($invoiceId <= 0 || $clientId <= 0) {
            throw PaymentException::callbackRejected();
        }

        $this->callbackAttemptId = $attemptId;
        $this->callbackMessage = 'Payment processed';

        return CallbackValidation::record(
            invoiceId: $invoiceId,
            clientId: $clientId,
            transactionId: $receipt,
            amount: number_format($paid, 2, '.', ''),
            fees: '0.00',
        );
    }

    public function recordPayment(CallbackValidation $payment, array $configuration): void
    {
        if (! $payment->shouldRecord || $payment->invoiceId === null || $payment->transactionId === null || $payment->amount === null) {
            throw PaymentException::callbackRejected();
        }

        $this->callbackToken($configuration);
        $attemptId = $this->callbackAttemptId;

        if ($attemptId === null) {
            throw PaymentException::callbackRejected();
        }

        try {
            $attempt = $this->attempts->find($attemptId);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if ($attempt === null) {
            throw PaymentException::callbackRejected();
        }

        $status = strtolower((string) ($attempt['status'] ?? ''));
        $attemptInvoiceId = (int) ($attempt['invoice_id'] ?? 0);
        $attemptClientId = (int) ($attempt['client_id'] ?? 0);
        $attemptAmount = (float) ($attempt['amount'] ?? 0);

        if ($attemptInvoiceId !== $payment->invoiceId || ($payment->clientId !== null && $attemptClientId !== $payment->clientId)) {
            throw PaymentException::callbackRejected();
        }

        if ($status === 'paid' && (string) ($attempt['mpesa_receipt'] ?? '') === $payment->transactionId) {
            $this->callbackMessage = 'Payment processed';

            return;
        }

        if (in_array($status, ['paid', 'processing', 'failed', 'review'], true)) {
            $this->callbackMessage = 'Already processed or under review';

            return;
        }

        if (! in_array($status, self::ACTIVE_ATTEMPT_STATUSES, true)) {
            throw PaymentException::callbackRejected();
        }

        if (abs((float) $payment->amount - $attemptAmount) > 0.001) {
            $this->markReview($attemptId, 'Callback amount does not match the stored payment attempt.');

            return;
        }

        try {
            $seen = $this->attempts->findByReceipt($payment->transactionId);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if ($seen !== null && (int) ($seen['id'] ?? 0) !== $attemptId) {
            $this->markReview($attemptId, 'M-Pesa receipt has already been used.');

            return;
        }

        try {
            $existing = $this->existingTransaction($payment->transactionId);

            if ($existing !== null) {
                if ($this->matchesExistingPayment($existing, $payment)) {
                    $this->markPaid($attemptId, $payment->transactionId, 'Payment already recorded.');
                    $this->callbackMessage = 'Payment processed';

                    return;
                }

                $this->markReview($attemptId, 'M-Pesa receipt has already been used in WHMCS.');

                return;
            }
        } catch (Throwable) {
            $this->markReview($attemptId, 'Could not verify whether the M-Pesa receipt was already recorded.');

            return;
        }

        try {
            $invoice = $this->invoice($payment->invoiceId);
        } catch (Throwable) {
            $this->markReview($attemptId, 'The invoice could not be verified for M-Pesa payment recording.');

            return;
        }

        if (
            $invoice['client_id'] !== ($payment->clientId ?? $attemptClientId)
            || $invoice['currency'] !== 'KES'
            || ! in_array(strtolower($invoice['status']), ['unpaid', 'overdue', 'payment pending'], true)
        ) {
            $this->markReview($attemptId, 'Invoice unavailable, already paid, or not KES.');

            return;
        }

        try {
            $claimed = $this->attempts->claimForProcessing($attemptId);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! $claimed) {
            try {
                $current = $this->attempts->find($attemptId);
            } catch (Throwable) {
                $current = null;
            }

            if ($current !== null && strtolower((string) ($current['status'] ?? '')) === 'paid') {
                $this->callbackMessage = 'Payment processed';

                return;
            }

            $this->callbackMessage = 'Already processed or under review';

            return;
        }

        try {
            $response = ($this->localApi)('AddInvoicePayment', [
                'invoiceid' => $payment->invoiceId,
                'transid' => $payment->transactionId,
                'gateway' => self::GATEWAY,
                'date' => date('Y-m-d H:i:s'),
                'amount' => $payment->amount,
                'fees' => $payment->fees ?? '0',
                'noemail' => true,
            ]);
        } catch (Throwable) {
            $response = null;
        }

        if (is_array($response) && ($response['result'] ?? null) === 'success') {
            $this->markPaid($attemptId, $payment->transactionId, 'Payment processed.');
            $this->callbackMessage = 'Payment processed';

            return;
        }

        try {
            $existing = $this->existingTransaction($payment->transactionId);
            $alreadyRecorded = $existing !== null && $this->matchesExistingPayment($existing, $payment);
        } catch (Throwable) {
            $alreadyRecorded = false;
        }

        if ($alreadyRecorded) {
            $this->markPaid($attemptId, $payment->transactionId, 'Payment already recorded.');
            $this->callbackMessage = 'Payment processed';

            return;
        }

        $this->markReview($attemptId, 'Payment callback needs administrator review.');
    }

    public function callbackResponse(CallbackValidation $payment): CallbackResponse
    {
        $message = $this->callbackMessage === '' ? 'Payment processed' : $this->callbackMessage;
        $this->callbackAttemptId = null;
        $this->callbackMessage = 'Payment processed';

        return CallbackResponse::json(['Result' => $message], 200);
    }

    public function queryStatus(StatusQueryContext $context, array $configuration): StatusResult
    {
        $this->assertGateway($context->gateway);

        if (! preg_match(self::REFERENCE_PATTERN, $context->reference)) {
            throw PaymentException::gatewayFailure();
        }

        try {
            $attempt = $this->attempts->findByReference($context->reference);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (
            $attempt === null
            || (int) ($attempt['invoice_id'] ?? 0) !== $context->invoiceId
            || (int) ($attempt['client_id'] ?? 0) !== $context->clientId
        ) {
            throw PaymentException::gatewayFailure();
        }

        $status = strtolower((string) ($attempt['status'] ?? ''));

        return match ($status) {
            'paid' => new StatusResult($context->reference, PaymentStatus::Completed, 'Payment received successfully.'),
            'failed' => new StatusResult($context->reference, PaymentStatus::Failed, 'The M-PESA request was cancelled or rejected. You can try again.'),
            'review' => new StatusResult($context->reference, PaymentStatus::Pending, 'Payment confirmation needs administrator review. Please do not pay again yet.'),
            'uncertain' => new StatusResult($context->reference, PaymentStatus::Pending, 'We could not confirm the request outcome. Please check your phone and do not initiate another payment yet.'),
            'initiating' => new StatusResult($context->reference, PaymentStatus::Pending, 'Your payment request is being submitted. Please wait.'),
            'processing' => new StatusResult($context->reference, PaymentStatus::Pending, 'Payment received. We are updating your invoice.'),
            'pending' => new StatusResult($context->reference, PaymentStatus::Pending, 'Waiting for Safaricom to confirm your payment.'),
            default => new StatusResult($context->reference, PaymentStatus::Pending, 'Your payment status is being checked. Please contact support if this continues.'),
        };
    }

    private function assertGateway(string $gateway): void
    {
        if ($gateway !== self::GATEWAY) {
            throw PaymentException::unsupportedGateway();
        }
    }

    /**
     * @param  array<string, mixed>  $configuration
     * @return array{environment: string, account_type: string, shortcode: string, business_shortcode: string, passkey: string, consumer_key: string, consumer_secret: string, callback_token: string}
     */
    private function initiateConfiguration(array $configuration): array
    {
        $environment = strtolower($this->configString($configuration, 'environment'));
        $environment = $environment === 'production' ? 'production' : 'sandbox';
        $accountType = strtolower($this->configString($configuration, 'activechannel'));

        if (! in_array($accountType, ['till', 'paybill'], true)) {
            throw PaymentException::gatewayUnavailable();
        }

        $consumerKey = $this->configString($configuration, 'consumerkey');
        $consumerSecret = $this->configString($configuration, 'consumersecret');
        $callbackToken = $this->callbackToken($configuration);

        if ($accountType === 'till') {
            $shortcode = $this->configString($configuration, 'tillshortcode');
            $businessShortcode = $this->configString($configuration, 'tillstorenumber');
            $passkey = $this->configString($configuration, 'tillpasskey');
        } else {
            $shortcode = $this->configString($configuration, 'paybillshortcode');
            $businessShortcode = $shortcode;
            $passkey = $this->configString($configuration, 'paybillpasskey');
        }

        if ($consumerKey === '' || $consumerSecret === '' || $shortcode === '' || $businessShortcode === '' || $passkey === '') {
            throw PaymentException::gatewayUnavailable();
        }

        return [
            'environment' => $environment,
            'account_type' => $accountType,
            'shortcode' => $shortcode,
            'business_shortcode' => $businessShortcode,
            'passkey' => $passkey,
            'consumer_key' => $consumerKey,
            'consumer_secret' => $consumerSecret,
            'callback_token' => $callbackToken,
        ];
    }

    /** @param array<string, mixed> $configuration */
    private function callbackToken(array $configuration): string
    {
        $token = $this->configString($configuration, 'callbacktoken');

        if ($token === '') {
            throw PaymentException::callbackNotConfigured();
        }

        return $token;
    }

    /** @param array<string, mixed> $configuration */
    private function configString(array $configuration, string $key): string
    {
        $value = $configuration[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    private function callbackUrl(string $url, string $token): string
    {
        if (! UrlPolicy::isHttpUrl($url)) {
            throw PaymentException::callbackNotConfigured();
        }

        $separator = str_contains($url, '?') ? '&' : '?';
        $callbackUrl = $url.$separator.'token='.rawurlencode($token);

        if (! UrlPolicy::isHttpUrl($callbackUrl)) {
            throw PaymentException::callbackNotConfigured();
        }

        return $callbackUrl;
    }

    /** @return array<string, mixed> */
    private function clientDetails(int $clientId): array
    {
        $response = $this->whmcsCall('GetClientsDetails', ['clientid' => $clientId]);
        $client = $response['client'] ?? null;

        return is_array($client) ? $client : $response;
    }

    private function normalizePhone(string $phone): string
    {
        $normalized = (string) preg_replace('/[\s\-()]/', '', $phone);
        $normalized = ltrim($normalized, '+');

        if (preg_match('/^0([17][0-9]{8})$/', $normalized, $matches)) {
            return '254'.$matches[1];
        }

        if (preg_match('/^([17][0-9]{8})$/', $normalized, $matches)) {
            return '254'.$matches[1];
        }

        if (preg_match('/^254([17][0-9]{8})$/', $normalized)) {
            return $normalized;
        }

        throw PaymentException::gatewayUnavailable();
    }

    private function payableAmount(InitiationContext $context): int
    {
        $invoice = $this->whmcsCall('GetInvoice', ['invoiceid' => $context->invoiceId]);
        $invoiceId = filter_var($invoice['invoiceid'] ?? null, FILTER_VALIDATE_INT);
        $clientId = filter_var($invoice['userid'] ?? null, FILTER_VALIDATE_INT);

        if ($invoiceId !== $context->invoiceId || $clientId !== $context->clientId) {
            throw PaymentException::gatewayFailure();
        }

        $amount = $context->amount;
        $balance = $invoice['balance'] ?? null;

        if (is_string($balance) || is_int($balance) || is_float($balance)) {
            $balance = trim((string) $balance);

            if ($balance !== '') {
                if (! preg_match(self::AMOUNT_PATTERN, $balance) || (float) $balance <= 0) {
                    throw PaymentException::gatewayUnavailable();
                }

                $amount = $balance;
            }
        }

        if (! preg_match(self::AMOUNT_PATTERN, $amount)) {
            throw PaymentException::gatewayUnavailable();
        }

        $whole = (int) ceil((float) $amount - 0.0000001);

        if ((float) $amount <= 0 || $whole <= 0) {
            throw PaymentException::gatewayUnavailable();
        }

        return $whole;
    }

    /** @param array<string, mixed> $attempt */
    private function activeAttemptResult(array $attempt): InitiationResult
    {
        $reference = (string) ($attempt['attempt_reference'] ?? '');

        if ($reference === '') {
            throw PaymentException::gatewayFailure();
        }

        $status = strtolower((string) ($attempt['status'] ?? ''));
        $message = match ($status) {
            'initiating' => 'An earlier M-Pesa payment request is still being submitted. Please wait.',
            'uncertain' => 'An earlier M-Pesa payment request is still being confirmed. Please check your phone and do not initiate another payment.',
            'processing' => 'Payment received. We are updating your invoice. Please wait.',
            default => 'An earlier M-Pesa payment request has already been sent to your phone. Check your phone and enter your M-PESA PIN, or wait for confirmation.',
        };

        return $this->awaitResult($reference, $message, in_array($status, ['initiating', 'uncertain', 'processing'], true) ? 10 : 5);
    }

    private function uncertainResult(string $reference): InitiationResult
    {
        return $this->awaitResult(
            $reference,
            'We could not confirm the M-Pesa request outcome. Please check your phone and do not initiate another payment yet.',
            10,
        );
    }

    private function awaitResult(string $reference, string $message, int $pollAfterSeconds): InitiationResult
    {
        return new InitiationResult(
            $reference,
            PaymentStatus::Pending,
            PaymentAction::awaitCustomer($message, $pollAfterSeconds),
        );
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
            try {
                $clientResponse = $this->whmcsCall('GetClientsDetails', ['clientid' => $clientId]);
            } catch (Throwable) {
                $clientResponse = [];
            }

            $clientDetails = is_array($clientResponse['client'] ?? null) ? $clientResponse['client'] : $clientResponse;
            $currency = strtoupper(trim(is_string($clientDetails['currency_code'] ?? null) ? $clientDetails['currency_code'] : ''));
        }

        if (
            $responseInvoiceId !== $invoiceId
            || $clientId === false
            || $clientId <= 0
            || $status === ''
            || ! preg_match(self::AMOUNT_PATTERN, $total)
            || $currency === ''
        ) {
            throw PaymentException::gatewayFailure();
        }

        return [
            'id' => $responseInvoiceId,
            'client_id' => $clientId,
            'status' => $status,
            'total' => $total,
            'currency' => $currency,
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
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

        if ($invoice['currency'] !== 'KES') {
            return false;
        }

        $recordedAmount = is_string($transaction['amountin'] ?? null) ? $transaction['amountin'] : '';
        $recordedFees = is_string($transaction['fees'] ?? null) ? $transaction['fees'] : '0';

        if (! preg_match(self::AMOUNT_PATTERN, $recordedAmount) || ! preg_match(self::AMOUNT_PATTERN, $recordedFees)) {
            return false;
        }

        return abs((float) $recordedAmount - (float) $payment->amount) <= 0.001
            && abs((float) $recordedFees - (float) ($payment->fees ?? '0')) <= 0.001;
    }

    private function markAttempt(int $attemptId, string $status, string $description): void
    {
        try {
            if ($status === 'failed') {
                $this->attempts->markFailed($attemptId, $description);
            } elseif ($status === 'uncertain') {
                $this->attempts->markUncertain($attemptId, $description);
            } else {
                $this->attempts->mark($attemptId, $status, $description, null, self::ACTIVE_ATTEMPT_STATUSES);
            }
        } catch (Throwable) {
        }
    }

    private function markReview(int $attemptId, string $description): void
    {
        try {
            $this->attempts->markReview($attemptId, $description);
        } catch (Throwable) {
        }

        $this->callbackMessage = 'Payment requires administrator review';
    }

    private function markPaid(int $attemptId, string $receipt, string $description): void
    {
        try {
            $this->attempts->markPaid($attemptId, $receipt, $description);
        } catch (Throwable) {
        }
    }
}
