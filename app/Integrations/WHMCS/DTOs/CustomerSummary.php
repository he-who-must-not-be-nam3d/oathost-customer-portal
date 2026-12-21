<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class CustomerSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public string $status,
        public string $currencyCode,
    ) {}

    /**
     * @return array{id: int, name: string, email: string, status: string, currency_code: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'currency_code' => $this->currencyCode,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            email: (string) $data['email'],
            status: (string) $data['status'],
            currencyCode: (string) $data['currency_code'],
        );
    }
}
