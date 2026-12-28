<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class WhmcsClientRecord
{
    public function __construct(
        public int $id,
        public string $firstName,
        public string $lastName,
        public ?string $companyName,
        public string $email,
        public string $status,
        public ?string $address1,
        public ?string $address2,
        public ?string $city,
        public ?string $state,
        public ?string $postcode,
        public ?string $country,
        public ?string $phoneNumber,
    ) {}

    public function displayName(): string
    {
        $name = trim($this->firstName.' '.$this->lastName);

        return $name !== '' ? $name : ($this->companyName ?: $this->email);
    }
}
