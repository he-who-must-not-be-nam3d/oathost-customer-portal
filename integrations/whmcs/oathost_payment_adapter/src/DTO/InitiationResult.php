<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentActionType;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentStatus;

final readonly class InitiationResult
{
    public function __construct(
        public string $reference,
        public PaymentStatus $status,
        public PaymentAction $action,
        public ?string $message = null,
    ) {
        if ($reference === '' || strlen($reference) > 191) {
            throw new InvalidArgumentException('The payment reference is invalid.');
        }

        if ($status === PaymentStatus::Pending && $action->type === PaymentActionType::None) {
            throw new InvalidArgumentException('A pending payment requires a customer action.');
        }

        if ($status !== PaymentStatus::Pending && $action->type !== PaymentActionType::None) {
            throw new InvalidArgumentException('A terminal payment cannot require a customer action.');
        }

        if ($message !== null && strlen($message) > 500) {
            throw new InvalidArgumentException('The payment message is too long.');
        }
    }

    /**
     * @return array{reference: string, status: string, action: array<string, mixed>, message: string|null}
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'status' => $this->status->value,
            'action' => $this->action->toArray(),
            'message' => $this->message,
        ];
    }
}
