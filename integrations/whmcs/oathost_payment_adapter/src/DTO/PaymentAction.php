<?php

namespace Oathost\WhmcsPaymentAdapter\DTO;

use InvalidArgumentException;
use Oathost\WhmcsPaymentAdapter\Enums\PaymentActionType;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;

final readonly class PaymentAction
{
    private const MAX_MESSAGE_LENGTH = 500;

    private function __construct(
        public PaymentActionType $type,
        public ?string $url = null,
        public ?string $message = null,
        public ?int $pollAfterSeconds = null,
    ) {}

    public static function redirect(string $url, ?string $message = null): self
    {
        if (! UrlPolicy::isHttpUrl($url)) {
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

    private static function assertMessage(?string $message): void
    {
        if ($message !== null && strlen($message) > self::MAX_MESSAGE_LENGTH) {
            throw new InvalidArgumentException('The payment action message is too long.');
        }
    }
}
