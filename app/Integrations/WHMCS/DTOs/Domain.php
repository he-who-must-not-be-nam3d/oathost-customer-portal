<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class Domain
{
    public function __construct(
        public int $id,
        public string $domainName,
        public string $status,
        public string $registrar,
        public ?CarbonImmutable $expiryDate,
        public ?CarbonImmutable $nextDueDate,
        public string $recurringAmount,
        public ?CarbonImmutable $registrationDate = null,
        public array $nameservers = [],
        public ?bool $autoRenew = null,
    ) {}

    public function isActive(): bool
    {
        return strcasecmp($this->status, 'Active') === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'domain_name' => $this->domainName,
            'status' => $this->status,
            'registrar' => $this->registrar,
            'expiry_date' => $this->expiryDate?->toIso8601String(),
            'next_due_date' => $this->nextDueDate?->toIso8601String(),
            'recurring_amount' => $this->recurringAmount,
            'registration_date' => $this->registrationDate?->toIso8601String(),
            'nameservers' => $this->nameservers,
            'auto_renew' => $this->autoRenew,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            domainName: (string) $data['domain_name'],
            status: (string) $data['status'],
            registrar: (string) $data['registrar'],
            expiryDate: isset($data['expiry_date']) ? CarbonImmutable::parse((string) $data['expiry_date']) : null,
            nextDueDate: isset($data['next_due_date']) ? CarbonImmutable::parse((string) $data['next_due_date']) : null,
            recurringAmount: (string) $data['recurring_amount'],
            registrationDate: isset($data['registration_date']) ? CarbonImmutable::parse((string) $data['registration_date']) : null,
            nameservers: is_array($data['nameservers'] ?? null) ? $data['nameservers'] : [],
            autoRenew: isset($data['auto_renew']) ? filter_var($data['auto_renew'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null,
        );
    }
}
