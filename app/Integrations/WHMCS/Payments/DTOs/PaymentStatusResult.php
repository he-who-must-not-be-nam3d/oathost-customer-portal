<?php

namespace App\Integrations\WHMCS\Payments\DTOs;

use App\Integrations\WHMCS\Payments\Enums\PaymentStatus;
use App\Integrations\WHMCS\Payments\PaymentAdapterException;
use InvalidArgumentException;

final readonly class PaymentStatusResult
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
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $allowedKeys = ['reference', 'status', 'message'];

        if (array_diff(array_keys($data), $allowedKeys) !== []) {
            throw PaymentAdapterException::invalidResponse('status', 'payment status');
        }

        $reference = $data['reference'] ?? null;
        $status = is_string($data['status'] ?? null) ? PaymentStatus::tryFrom($data['status']) : null;
        $message = $data['message'] ?? null;

        if (! is_string($reference) || $status === null || ($message !== null && ! is_string($message))) {
            throw PaymentAdapterException::invalidResponse('status', 'payment status');
        }

        try {
            return new self($reference, $status, $message);
        } catch (InvalidArgumentException) {
            throw PaymentAdapterException::invalidResponse('status', 'payment status');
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
