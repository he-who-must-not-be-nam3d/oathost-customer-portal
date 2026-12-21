<?php

namespace App\Integrations\WHMCS;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhmcsApi implements WhmcsApiContract
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function call(string $action, array $parameters = []): Response
    {
        $url = rtrim((string) config('whmcs.url'), '/');
        $identifier = (string) config('whmcs.api_identifier');
        $secret = (string) config('whmcs.api_secret');

        if ($url === '' || $identifier === '' || $secret === '') {
            throw new RuntimeException('WHMCS API credentials are not configured.');
        }

        $timeout = max(1, (int) config('whmcs.timeout', 15));
        $connectTimeout = min($timeout, max(1, (int) config('whmcs.connect_timeout', 5)));

        try {
            return Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->asForm()
                ->post($url.'/includes/api.php', array_merge($parameters, [
                    'identifier' => $identifier,
                    'secret' => $secret,
                    'action' => $action,
                    'responsetype' => 'json',
                ]));
        } catch (ConnectionException $exception) {
            throw WhmcsApiException::fromConnectionFailure($action, $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function callOrFail(string $action, array $parameters = []): array
    {
        $response = $this->call($action, $parameters);
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new WhmcsApiException(sprintf('WHMCS %s returned HTTP %d.', $action, $response->status()));
        }

        if (($data['result'] ?? null) !== 'success') {
            throw WhmcsApiException::fromResponse($data, $action);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>|null
     */
    public function callOrNull(string $action, array $parameters = []): ?array
    {
        $response = $this->call($action, $parameters);
        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || ($data['result'] ?? null) !== 'success') {
            return null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $client
     */
    public function addClient(array $client): int
    {
        $data = $this->callOrFail('AddClient', $client);

        if (! isset($data['clientid']) || ! is_numeric($data['clientid'])) {
            throw new RuntimeException('WHMCS AddClient response did not contain a client ID.');
        }

        return (int) $data['clientid'];
    }

    public function findClientIdByEmail(string $email): ?int
    {
        $data = $this->callOrNull('GetClientsDetails', ['email' => $email]);
        $client = $data['client'] ?? null;

        if (! is_array($client)) {
            return null;
        }

        $id = $client['id'] ?? $client['client_id'] ?? $client['clientid'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }
}
