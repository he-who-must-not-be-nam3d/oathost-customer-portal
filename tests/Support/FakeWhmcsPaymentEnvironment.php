<?php

namespace Tests\Support;

use Oathost\WhmcsPaymentAdapter\Contracts\PaymentEnvironment;
use Oathost\WhmcsPaymentAdapter\DTO\InvoiceSummary;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;

final class FakeWhmcsPaymentEnvironment implements PaymentEnvironment
{
    /** @var array<int, InvoiceSummary> */
    public array $invoices = [];

    /** @var array<string, array<string, mixed>> */
    public array $gatewayConfigurations = [];

    public ?string $callbackUrl = 'https://billing.example/whmcs/modules/addons/oathost_payment_adapter/callback.php';

    /** @var array<int, string> */
    public array $gatewayConfigurationCalls = [];

    public function invoice(int $invoiceId): ?InvoiceSummary
    {
        return $this->invoices[$invoiceId] ?? null;
    }

    public function gatewayConfiguration(string $gateway): ?array
    {
        $this->gatewayConfigurationCalls[] = $gateway;

        return $this->gatewayConfigurations[$gateway] ?? null;
    }

    public function callbackUrl(string $gateway): string
    {
        if ($this->callbackUrl === null) {
            throw PaymentException::callbackNotConfigured();
        }

        return rtrim($this->callbackUrl, '/').'?gateway='.rawurlencode($gateway);
    }
}
