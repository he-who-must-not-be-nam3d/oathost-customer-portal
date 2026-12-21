<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class Invoice
{
    public function __construct(
        public int $id,
        public string $number,
        public ?CarbonImmutable $date,
        public ?CarbonImmutable $dueDate,
        public string $total,
        public string $status,
        public string $currencyCode,
    ) {}

    public function isOutstanding(): bool
    {
        return in_array($this->status, ['Unpaid', 'Overdue', 'Payment Pending'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'date' => $this->date?->toIso8601String(),
            'due_date' => $this->dueDate?->toIso8601String(),
            'total' => $this->total,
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
            number: (string) $data['number'],
            date: isset($data['date']) ? CarbonImmutable::parse((string) $data['date']) : null,
            dueDate: isset($data['due_date']) ? CarbonImmutable::parse((string) $data['due_date']) : null,
            total: (string) $data['total'],
            status: (string) $data['status'],
            currencyCode: (string) $data['currency_code'],
        );
    }
}
