<?php

namespace Oathost\WhmcsPaymentAdapter;

final class Signature
{
    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp."\n".$body, $secret);
    }

    public static function verify(string $timestamp, string $body, string $signature, string $secret, int $toleranceSeconds, ?int $now = null): bool
    {
        if ($secret === '' || ! ctype_digit($timestamp) || strlen($timestamp) > 12) {
            return false;
        }

        $toleranceSeconds = max(30, min($toleranceSeconds, 900));
        $now ??= time();

        if (abs($now - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        $signature = strtolower(trim($signature));

        if (! preg_match('/^[a-f0-9]{64}$/', $signature)) {
            return false;
        }

        return hash_equals(self::sign($timestamp, $body, $secret), $signature);
    }
}
