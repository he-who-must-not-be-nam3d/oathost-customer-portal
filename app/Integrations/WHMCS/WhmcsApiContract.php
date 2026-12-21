<?php

namespace App\Integrations\WHMCS;

use Illuminate\Http\Client\Response;

interface WhmcsApiContract
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function call(string $action, array $parameters = []): Response;

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function callOrFail(string $action, array $parameters = []): array;

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>|null
     */
    public function callOrNull(string $action, array $parameters = []): ?array;

    /**
     * @param  array<string, mixed>  $client
     */
    public function addClient(array $client): int;

    public function findClientIdByEmail(string $email): ?int;
}
