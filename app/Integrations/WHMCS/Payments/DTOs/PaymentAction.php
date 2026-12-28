<?php

namespace App\Integrations\WHMCS\Payments\DTOs;

use App\Integrations\WHMCS\Payments\Enums\PaymentActionType;
use App\Integrations\WHMCS\Payments\PaymentAdapterException;
use InvalidArgumentException;

final readonly class PaymentAction
{
    private const MAX_URL_LENGTH = 2048;

    private const MAX_MESSAGE_LENGTH = 500;

    private function __construct(
        public PaymentActionType $type,
        public ?string $url = null,
        public ?string $message = null,
        public ?int $pollAfterSeconds = null,
    ) {}

    public static function redirect(string $url, ?string $message = null): self
    {
        if (! self::isValidUrl($url)) {
            throw new InvalidArgumentException('A payment redirect requires a valid HTTP(S) URL.');
        }

        self::assertMessage($message);

        return new self(PaymentActionType::Redirect, $url, $message);
    }

    public static function awaitCustomer(?string $message = null, ?int $pollAfterSeconds = null): self
    {
        self::assertMessage($message);

        if ($pollAfterSeconds !== null && ($pollAfterSeconds < 1 || $pollAfterSeconds > 300)) {
            throw new InvalidArgumentException('The payment poll interval must be between 1 and 300 seconds.');
        }

        return new self(PaymentActionType::AwaitCustomer, null, $message, $pollAfterSeconds);
    }

    public static function none(): self
    {
        return new self(PaymentActionType::None);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $allowedKeys = ['type', 'url', 'message', 'poll_after_seconds'];

        if (array_diff(array_keys($data), $allowedKeys) !== []) {
            throw PaymentAdapterException::invalidResponse('payment initiation', 'payment action');
        }

        $type = is_string($data['type'] ?? null) ? PaymentActionType::tryFrom($data['type']) : null;

        if ($type === null) {
            throw PaymentAdapterException::invalidResponse('payment initiation', 'payment action type');
        }

        $url = $data['url'] ?? null;
        $message = $data['message'] ?? null;
        $pollAfterSeconds = $data['poll_after_seconds'] ?? null;

        if (($url !== null && ! is_string($url)) || ($message !== null && ! is_string($message)) || ($pollAfterSeconds !== null && ! is_int($pollAfterSeconds))) {
            throw PaymentAdapterException::invalidResponse('payment initiation', 'payment action');
        }

        try {
            return match ($type) {
                PaymentActionType::Redirect => self::redirect((string) $url, $message),
                PaymentActionType::AwaitCustomer => self::awaitCustomer($message, $pollAfterSeconds),
                PaymentActionType::None => self::none(),
            };
        } catch (InvalidArgumentException) {
            throw PaymentAdapterException::invalidResponse('payment initiation', 'payment action');
        }
    }

    /**
     * @return array{type: string, url: string|null, message: string|null, poll_after_seconds: int|null}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'url' => $this->url,
            'message' => $this->message,
            'poll_after_seconds' => $this->pollAfterSeconds,
        ];
    }

    public static function isValidUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && ! empty($parts['host'])
            && ! isset($parts['user'])
            && ! isset($parts['pass']);
    }

    private static function assertMessage(?string $message): void
    {
        if ($message !== null && strlen($message) > self::MAX_MESSAGE_LENGTH) {
            throw new InvalidArgumentException('The payment action message is too long.');
        }
    }
}
