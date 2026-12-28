<?php

namespace Oathost\WhmcsPaymentAdapter\Runtime;

use Oathost\WhmcsPaymentAdapter\Config;
use Oathost\WhmcsPaymentAdapter\Contracts\PaymentEnvironment;
use Oathost\WhmcsPaymentAdapter\DTO\InvoiceSummary;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;
use Throwable;

final class WhmcsPaymentEnvironment implements PaymentEnvironment
{
    /** @var array<int, InvoiceSummary|null> */
    private array $invoices = [];

    /** @var array<string, string> */
    private array $clientCurrencies = [];

    /** @var array<string, array<string, mixed>|null> */
    private array $gatewayConfigurations = [];

    public function __construct(
        private ?string $callbackBaseUrl = null,
    ) {}

    public function invoice(int $invoiceId): ?InvoiceSummary
    {
        if (array_key_exists($invoiceId, $this->invoices)) {
            return $this->invoices[$invoiceId];
        }

        if ($invoiceId <= 0 || ! function_exists('localAPI')) {
            return $this->invoices[$invoiceId] = null;
        }

        try {
            $response = localAPI('GetInvoice', ['invoiceid' => $invoiceId]);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ($response['result'] ?? null) !== 'success') {
            return $this->invoices[$invoiceId] = null;
        }

        $responseInvoiceId = filter_var($response['invoiceid'] ?? null, FILTER_VALIDATE_INT);
        $clientId = filter_var($response['userid'] ?? null, FILTER_VALIDATE_INT);
        $status = trim(is_string($response['status'] ?? null) ? $response['status'] : '');
        $total = trim(is_string($response['total'] ?? null) ? $response['total'] : '');
        $currency = trim(is_string($response['currencycode'] ?? null) ? $response['currencycode'] : '');

        if ($responseInvoiceId !== $invoiceId || $clientId === false || $clientId <= 0 || $status === '' || ! preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,8})?$/', $total)) {
            throw PaymentException::gatewayFailure();
        }

        if ($currency === '') {
            $currency = $this->clientCurrency($clientId);
        }

        $paymentMethod = is_string($response['paymentmethod'] ?? null) ? trim($response['paymentmethod']) : '';

        return $this->invoices[$invoiceId] = new InvoiceSummary(
            id: $responseInvoiceId,
            clientId: $clientId,
            status: $status,
            total: $total,
            currency: $currency,
            paymentMethod: $paymentMethod,
        );
    }

    public function gatewayConfiguration(string $gateway): ?array
    {
        if (array_key_exists($gateway, $this->gatewayConfigurations)) {
            return $this->gatewayConfigurations[$gateway];
        }

        if (! UrlPolicy::isGatewaySlug($gateway) || ! function_exists('localAPI') || ! function_exists('getGatewayVariables')) {
            return $this->gatewayConfigurations[$gateway] = null;
        }

        try {
            $response = localAPI('GetPaymentMethods');
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ($response['result'] ?? null) !== 'success') {
            return $this->gatewayConfigurations[$gateway] = null;
        }

        $methods = $response['paymentmethods']['paymentmethod'] ?? null;

        if (! is_array($methods)) {
            return $this->gatewayConfigurations[$gateway] = null;
        }

        if (isset($methods['module'])) {
            $methods = [$methods];
        }

        $available = false;

        foreach ($methods as $method) {
            if (is_array($method) && is_string($method['module'] ?? null) && $method['module'] === $gateway) {
                $available = true;

                break;
            }
        }

        if (! $available) {
            return $this->gatewayConfigurations[$gateway] = null;
        }

        try {
            $configuration = getGatewayVariables($gateway);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($configuration)) {
            return $this->gatewayConfigurations[$gateway] = null;
        }

        return $this->gatewayConfigurations[$gateway] = $configuration;
    }

    public function callbackUrl(string $gateway): string
    {
        $base = $this->callbackBaseUrl ?? Config::callbackBaseUrl();
        $normalized = UrlPolicy::normalizeBaseUrl($base, Config::allowHttp());

        if ($normalized === null) {
            throw PaymentException::callbackNotConfigured();
        }

        return $normalized.'/modules/addons/oathost_payment_adapter/callback.php?gateway='.rawurlencode($gateway);
    }

    private function clientCurrency(int $clientId): string
    {
        if (isset($this->clientCurrencies[$clientId])) {
            return $this->clientCurrencies[$clientId];
        }

        try {
            $response = localAPI('GetClientsDetails', ['clientid' => $clientId]);
        } catch (Throwable $exception) {
            throw PaymentException::gatewayFailure($exception);
        }

        if (! is_array($response) || ($response['result'] ?? null) !== 'success') {
            return $this->clientCurrencies[$clientId] = '';
        }

        $client = $response['client'] ?? null;
        $currency = is_array($client) && is_string($client['currency_code'] ?? null)
            ? trim($client['currency_code'])
            : (is_string($response['currency_code'] ?? null) ? trim($response['currency_code']) : '');

        return $this->clientCurrencies[$clientId] = $currency;
    }
}
