<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class Payment
{
    public function __construct(
        public int $id,
        public ?int $invoiceId,
        public string $gateway,
        public string $description,
        public string $amount,
        public ?CarbonImmutable $date,
        public string $amountOut = '0.00',
        public string $fees = '0.00',
    ) {}

    public function isRefundOrPayout(): bool
    {
        return (float) $this->amountOut > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoiceId,
            'gateway' => $this->gateway,
            'description' => $this->description,
            'amount' => $this->amount,
            'amount_out' => $this->amountOut,
            'fees' => $this->fees,
            'date' => $this->date?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            invoiceId: isset($data['invoice_id']) ? (int) $data['invoice_id'] : null,
            gateway: (string) $data['gateway'],
            description: (string) $data['description'],
            amount: (string) $data['amount'],
            date: isset($data['date']) ? CarbonImmutable::parse((string) $data['date']) : null,
            amountOut: (string) ($data['amount_out'] ?? '0.00'),
            fees: (string) ($data['fees'] ?? '0.00'),
        );
    }
}
