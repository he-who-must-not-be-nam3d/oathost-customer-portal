<?php

namespace App\Integrations\WHMCS\Payments;

use App\Integrations\WHMCS\Payments\DTOs\PaymentInitiationResult;
use App\Models\User;

class PaymentAttemptStore
{
    private const SESSION_KEY = 'payments.attempts';

    private const STK_POLLING_SESSION_KEY = 'payments.stk_polling';

    private const STK_POLLING_TTL_SECONDS = 90;

    public function put(User $user, int $invoiceId, string $gateway, PaymentInitiationResult $result): void
    {
        if (
            $invoiceId <= 0
            || preg_match('/^[a-z0-9][a-z0-9_]{0,63}$/', $gateway) !== 1
            || $result->reference === ''
            || strlen($result->reference) > 191
            || preg_match('/[\x00-\x1F\x7F]/', $result->reference) === 1
        ) {
            return;
        }

        $attempts = session()->get(self::SESSION_KEY, []);
        $attempts = is_array($attempts) ? $attempts : [];

        $attempts[(string) $invoiceId] = [
            'user_id' => (int) $user->getKey(),
            'gateway' => $gateway,
            'reference' => $result->reference,
            'message' => $result->action->message ?? $result->message,
            'poll_after_seconds' => $result->action->pollAfterSeconds,
            'recorded_at' => now()->timestamp,
        ];

        session()->put(self::SESSION_KEY, $attempts);
    }

    public function startStkPolling(User $user, int $invoiceId, ?string $message = null): void
    {
        if ($invoiceId <= 0) {
            return;
        }

        $message = is_string($message) ? trim($message) : null;

        if ($message === '' || ($message !== null && strlen($message) > 500)) {
            $message = null;
        }

        session()->put(self::STK_POLLING_SESSION_KEY, [
            'user_id' => (int) $user->getKey(),
            'invoice_id' => $invoiceId,
            'message' => $message,
            'expires_at' => now()->timestamp + self::STK_POLLING_TTL_SECONDS,
        ]);
    }

    /**
     * @return array{remaining_seconds: int, message: string|null}|null
     */
    public function stkPolling(User $user, int $invoiceId): ?array
    {
        if ($invoiceId <= 0) {
            return null;
        }

        $polling = session()->get(self::STK_POLLING_SESSION_KEY);
        $now = now()->timestamp;

        if (
            ! is_array($polling)
            || (int) ($polling['user_id'] ?? 0) !== (int) $user->getKey()
            || (int) ($polling['invoice_id'] ?? 0) !== $invoiceId
            || ! is_int($polling['expires_at'] ?? null)
        ) {
            return null;
        }

        $remaining = $polling['expires_at'] - $now;

        if ($remaining <= 0) {
            session()->forget(self::STK_POLLING_SESSION_KEY);

            return null;
        }

        $message = $polling['message'] ?? null;

        if (! is_string($message) || $message === '' || strlen($message) > 500) {
            $message = null;
        }

        return [
            'remaining_seconds' => min(self::STK_POLLING_TTL_SECONDS, $remaining),
            'message' => $message,
        ];
    }

    public function clearStkPolling(User $user): void
    {
        $polling = session()->get(self::STK_POLLING_SESSION_KEY);

        if (is_array($polling) && (int) ($polling['user_id'] ?? 0) === (int) $user->getKey()) {
            session()->forget(self::STK_POLLING_SESSION_KEY);
        }
    }

    /**
     * @return array{gateway: string, reference: string, message: string|null, poll_after_seconds: int|null, recorded_at: int}|null
     */
    public function get(User $user, int $invoiceId): ?array
    {
        if ($invoiceId <= 0) {
            return null;
        }

        $attempts = session()->get(self::SESSION_KEY, []);
        $attempt = is_array($attempts) ? ($attempts[(string) $invoiceId] ?? null) : null;

        if (! is_array($attempt) || (int) ($attempt['user_id'] ?? 0) !== (int) $user->getKey()) {
            return null;
        }

        $gateway = $attempt['gateway'] ?? null;
        $reference = $attempt['reference'] ?? null;
        $message = $attempt['message'] ?? null;
        $pollAfterSeconds = $attempt['poll_after_seconds'] ?? null;
        $recordedAt = $attempt['recorded_at'] ?? null;

        if (
            ! is_string($gateway)
            || preg_match('/^[a-z0-9][a-z0-9_]{0,63}$/', $gateway) !== 1
            || ! is_string($reference)
            || $reference === ''
            || strlen($reference) > 191
            || preg_match('/[\x00-\x1F\x7F]/', $reference) === 1
            || ($message !== null && (! is_string($message) || strlen($message) > 500))
            || ($pollAfterSeconds !== null && (! is_int($pollAfterSeconds) || $pollAfterSeconds < 1 || $pollAfterSeconds > 300))
            || ! is_int($recordedAt)
            || $recordedAt <= 0
        ) {
            return null;
        }

        return [
            'gateway' => $gateway,
            'reference' => $reference,
            'message' => $message,
            'poll_after_seconds' => $pollAfterSeconds,
            'recorded_at' => $recordedAt,
        ];
    }
}
