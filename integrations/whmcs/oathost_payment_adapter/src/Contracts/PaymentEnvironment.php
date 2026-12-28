<?php

namespace Oathost\WhmcsPaymentAdapter\Contracts;

use Oathost\WhmcsPaymentAdapter\DTO\InvoiceSummary;

interface PaymentEnvironment
{
    public function invoice(int $invoiceId): ?InvoiceSummary;

    /**
     * Return the configured gateway module settings, or null when unavailable.
     *
     * @return array<string, mixed>|null
     */
    public function gatewayConfiguration(string $gateway): ?array;

    public function callbackUrl(string $gateway): string;
}
