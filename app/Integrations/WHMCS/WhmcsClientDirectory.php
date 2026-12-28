<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\WhmcsClientPage;

class WhmcsClientDirectory
{
    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    public function page(int $offset = 0, int $limit = 100): WhmcsClientPage
    {
        if ($offset < 0 || $limit < 1 || $limit > 100) {
            throw WhmcsApiException::invalidResponse('GetClients', 'pagination');
        }

        $data = $this->api->callOrFail('GetClients', [
            'limitstart' => $offset,
            'limitnum' => $limit,
        ]);

        return $this->mapper->whmcsClientPage($data);
    }
}
