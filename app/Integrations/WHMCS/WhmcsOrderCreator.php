<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\CreatedOrder;

class WhmcsOrderCreator
{
    public function __construct(
        private WhmcsApiContract $api,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function create(int $clientId, string $paymentMethod, array $lines): CreatedOrder
    {
        if ($clientId <= 0) {
            throw WhmcsApiException::invalidResponse('AddOrder', 'customer ID');
        }

        if (trim($paymentMethod) === '') {
            throw WhmcsApiException::invalidResponse('AddOrder', 'payment method');
        }

        if ($lines === []) {
            throw WhmcsApiException::invalidResponse('AddOrder', 'order items');
        }

        $parameters = [
            'clientid' => $clientId,
            'paymentmethod' => $paymentMethod,
            'noemail' => true,
            'noinvoiceemail' => true,
            'pid' => [],
            'qty' => [],
            'domain' => [],
            'billingcycle' => [],
            'domaintype' => [],
            'regperiod' => [],
            'eppcode' => [],
            'configoptions' => [],
            'customfields' => [],
        ];

        foreach ($lines as $line) {
            $parameters['pid'][] = (int) $line['product_id'];
            $parameters['qty'][] = max(1, (int) ($line['quantity'] ?? 1));
            $parameters['domain'][] = (string) ($line['domain_name'] ?? '');
            $parameters['billingcycle'][] = (string) $line['billing_cycle'];
            $parameters['domaintype'][] = (string) ($line['domain_type'] ?? '');
            $parameters['regperiod'][] = (int) ($line['regperiod'] ?? 0);
            $parameters['eppcode'][] = ($line['domain_type'] ?? null) === 'transfer' ? (string) ($line['epp_code'] ?? '') : '';
            $parameters['configoptions'][] = base64_encode(serialize($line['config_options'] ?? []));
            $parameters['customfields'][] = base64_encode(serialize($line['custom_fields'] ?? []));
        }

        $data = $this->api->callOrFail('AddOrder', $parameters);
        $orderId = $data['orderid'] ?? null;

        if (! is_numeric($orderId) || (int) $orderId <= 0) {
            throw WhmcsApiException::invalidResponse('AddOrder', 'order ID');
        }

        $invoiceId = $data['invoiceid'] ?? null;

        return new CreatedOrder(
            orderId: (int) $orderId,
            invoiceId: is_numeric($invoiceId) && (int) $invoiceId > 0 ? (int) $invoiceId : null,
        );
    }
}
