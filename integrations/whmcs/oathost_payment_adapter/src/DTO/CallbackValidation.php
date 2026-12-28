<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;

final readonly class CallbackValidation
{
    private const AMOUNT_PATTERN = '/^(?:0|[1-9]\d{0,11})(?:\.\d{1,8})?$/';

    private function __construct(
        public bool $shouldRecord,
        public ?int $invoiceId = null,
        public ?int $clientId = null,
        public ?string $transactionId = null,
        public ?string $amount = null,
        public ?string $fees = null,
    ) {}

    public static function ignore(): self
    {
        return new self(false);
    }

    public static function record(int $invoiceId, ?int $clientId, string $transactionId, string $amount, string $fees = '0.00'): self
    {
        if ($invoiceId <= 0 || ($clientId !== null && $clientId <= 0)) {
            throw new InvalidArgumentException('The callback invoice or client ID is invalid.');
        }

        if ($transactionId === '' || strlen($transactionId) > 191 || preg_match('/[\x00-\x1F\x7F]/', $transactionId)) {
            throw new InvalidArgumentException('The callback transaction ID is invalid.');
        }

        if (! preg_match(self::AMOUNT_PATTERN, $amount) || (float) $amount <= 0 || ! preg_match(self::AMOUNT_PATTERN, $fees)) {
            throw new InvalidArgumentException('The callback amount or fee is invalid.');
        }

        return new self(true, $invoiceId, $clientId, $transactionId, $amount, $fees);
    }

    public function withResolvedClientId(int $clientId): self
    {
        if (! $this->shouldRecord || $this->clientId !== null || $clientId <= 0) {
            return $this;
        }

        return new self(true, $this->invoiceId, $clientId, $this->transactionId, $this->amount, $this->fees);
    }
}
