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
     * @param  array<int, string>  $nameservers
     */
    public function create(int $clientId, string $paymentMethod, array $lines, array $nameservers = []): CreatedOrder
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
        $hasProduct = false;

        foreach ($lines as $line) {
            if (($line['type'] ?? null) === 'domain') {
                $parameters['domain'][] = (string) $line['domain_name'];
                $parameters['domaintype'][] = (string) $line['domain_type'];
                $parameters['regperiod'][] = (int) $line['regperiod'];
                $parameters['eppcode'][] = $line['domain_type'] === 'transfer' ? (string) ($line['epp_code'] ?? '') : '';

                continue;
            }

            $hasProduct = true;
            $parameters['pid'][] = (int) $line['product_id'];
            $parameters['qty'][] = max(1, (int) ($line['quantity'] ?? 1));
            $parameters['domain'][] = (string) ($line['domain_name'] ?? '');
            $parameters['billingcycle'][] = (string) $line['billing_cycle'];
            $domainType = (string) ($line['domain_type'] ?? '');
            $parameters['domaintype'][] = in_array($domainType, ['register', 'transfer'], true) ? $domainType : '';
            $parameters['regperiod'][] = (int) ($line['regperiod'] ?? 0);
            $parameters['eppcode'][] = $domainType === 'transfer' ? (string) ($line['epp_code'] ?? '') : '';
            $parameters['configoptions'][] = base64_encode(serialize($line['config_options'] ?? []));
            $parameters['customfields'][] = base64_encode(serialize($line['custom_fields'] ?? []));
        }

        if (! $hasProduct) {
            unset($parameters['pid'], $parameters['qty'], $parameters['billingcycle'], $parameters['configoptions'], $parameters['customfields']);
        }

        foreach (array_slice($nameservers, 0, 5) as $index => $nameserver) {
            $nameserver = trim($nameserver);

            if ($nameserver !== '') {
                $parameters['nameserver'.($index + 1)] = $nameserver;
            }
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
