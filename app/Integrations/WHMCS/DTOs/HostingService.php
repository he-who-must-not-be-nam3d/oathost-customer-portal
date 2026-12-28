<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class HostingService
{
    public function __construct(
        public int $id,
        public string $productName,
        public ?string $domain,
        public string $status,
        public string $billingCycle,
        public ?CarbonImmutable $nextDueDate,
        public string $recurringAmount,
        public ?CarbonImmutable $registrationDate = null,
        public ?string $groupName = null,
    ) {}

    public function category(): string
    {
        return $this->groupName ?: 'Other';
    }

    public function isActive(): bool
    {
        return strcasecmp($this->status, 'Active') === 0;
    }

    public function isSuspended(): bool
    {
        return strcasecmp($this->status, 'Suspended') === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'product_name' => $this->productName,
            'domain' => $this->domain,
            'status' => $this->status,
            'billing_cycle' => $this->billingCycle,
            'next_due_date' => $this->nextDueDate?->toIso8601String(),
            'recurring_amount' => $this->recurringAmount,
            'registration_date' => $this->registrationDate?->toIso8601String(),
            'group_name' => $this->groupName,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            productName: (string) $data['product_name'],
            domain: isset($data['domain']) ? (string) $data['domain'] : null,
            status: (string) $data['status'],
            billingCycle: (string) $data['billing_cycle'],
            nextDueDate: isset($data['next_due_date']) ? CarbonImmutable::parse((string) $data['next_due_date']) : null,
            recurringAmount: (string) $data['recurring_amount'],
            registrationDate: isset($data['registration_date']) ? CarbonImmutable::parse((string) $data['registration_date']) : null,
            groupName: isset($data['group_name']) ? (string) $data['group_name'] : null,
        );
    }
}
