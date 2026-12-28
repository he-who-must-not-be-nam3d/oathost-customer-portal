<?php

namespace App\Integrations\WHMCS;

class WhmcsOrderAcceptor
{
    public function __construct(
        private WhmcsApiContract $api,
    ) {}

    public function accept(int $orderId): void
    {
        if ($orderId <= 0) {
            throw WhmcsApiException::invalidResponse('AcceptOrder', 'order ID');
        }

        $this->api->callOrFail('AcceptOrder', [
            'orderid' => $orderId,
            'autosetup' => true,
            'sendemail' => false,
            'sendregistrar' => true,
        ]);
    }
}
