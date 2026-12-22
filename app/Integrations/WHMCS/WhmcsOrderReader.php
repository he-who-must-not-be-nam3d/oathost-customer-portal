<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\WhmcsOrder;

class WhmcsOrderReader
{
    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    public function order(int $clientId, int $orderId): ?WhmcsOrder
    {
        if ($clientId <= 0 || $orderId <= 0) {
            throw WhmcsApiException::invalidResponse('GetOrders', 'customer and order IDs');
        }

        $data = $this->api->callOrFail('GetOrders', [
            'userid' => $clientId,
            'id' => $orderId,
            'limitnum' => 1,
        ]);
        $responseClientId = $data['userid'] ?? null;

        if (is_numeric($responseClientId) && (int) $responseClientId !== $clientId) {
            return null;
        }

        foreach ($this->mapper->orders($data) as $order) {
            if ($order->id === $orderId && $order->clientId === $clientId) {
                return $order;
            }
        }

        return null;
    }
}
