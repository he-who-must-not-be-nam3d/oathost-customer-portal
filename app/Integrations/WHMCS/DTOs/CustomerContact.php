<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class CustomerContact
{
    /**
     * @param  array<string, mixed>  $localAttributes
     */
    public function __construct(
        public int $clientId,
        public string $email,
        public array $localAttributes,
    ) {}
}
