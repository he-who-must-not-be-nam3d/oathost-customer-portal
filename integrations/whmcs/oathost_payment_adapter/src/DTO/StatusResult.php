<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentStatus;

final readonly class StatusResult
{
    public function __construct(
        public string $reference,
        public PaymentStatus $status,
        public ?string $message = null,
    ) {
        if ($reference === '' || strlen($reference) > 191) {
            throw new InvalidArgumentException('The payment reference is invalid.');
        }

        if ($message !== null && strlen($message) > 500) {
            throw new InvalidArgumentException('The payment message is too long.');
        }
    }

    /**
     * @return array{reference: string, status: string, message: string|null}
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'status' => $this->status->value,
            'message' => $this->message,
        ];
    }
}
