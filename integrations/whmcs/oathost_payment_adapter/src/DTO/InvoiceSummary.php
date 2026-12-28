<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

final readonly class InvoiceSummary
{
    public function __construct(
        public int $id,
        public int $clientId,
        public string $status,
        public string $total,
        public string $currency,
        public string $paymentMethod = '',
    ) {}

    public function isPaid(): bool
    {
        return strcasecmp($this->status, 'Paid') === 0;
    }

    public function canInitiate(): bool
    {
        return in_array(strtolower($this->status), ['unpaid', 'overdue'], true);
    }

    public function isOutstanding(): bool
    {
        return in_array(strtolower($this->status), ['unpaid', 'overdue', 'payment pending'], true);
    }
}
