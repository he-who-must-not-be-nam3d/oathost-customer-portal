<?php

namespace App\Integrations\WHMCS\Payments\DTOs;

use App\Integrations\WHMCS\Payments\Enums\PaymentActionType;
use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\PaymentAdapterException;
use InvalidArgumentException;

final readonly class PaymentInitiationResult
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
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $allowedKeys = ['reference', 'status', 'action', 'message'];

        if (array_diff(array_keys($data), $allowedKeys) !== []) {
            throw PaymentAdapterException::invalidResponse('initiate', 'payment result');
        }

        $reference = $data['reference'] ?? null;
        $status = is_string($data['status'] ?? null) ? PaymentStatus::tryFrom($data['status']) : null;
        $action = $data['action'] ?? null;
        $message = $data['message'] ?? null;

        if (! is_string($reference) || $status === null || ! is_array($action) || ($message !== null && ! is_string($message))) {
            throw PaymentAdapterException::invalidResponse('initiate', 'payment result');
        }

        try {
            return new self($reference, $status, PaymentAction::fromArray($action), $message);
        } catch (InvalidArgumentException) {
            throw PaymentAdapterException::invalidResponse('initiate', 'payment result');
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
