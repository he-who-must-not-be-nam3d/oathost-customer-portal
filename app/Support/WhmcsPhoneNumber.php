<?php

namespace App\Support;

class WhmcsPhoneNumber
{
    public static function forWhmcs(?string $phone, ?string $country = null): string
    {
        $raw = trim((string) $phone);

        if ($raw === '') {
            return '';
        }

        if (preg_match('/^\+\d+\.\d+$/', $raw) === 1) {
            return $raw;
        }

        $international = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($raw, '00')) {
            $digits = substr($digits, 2);
        }

        $digits = ltrim($digits, '0');

        if ($digits === '') {
            return $raw;
        }

        $codes = config('country_calling_codes', []);
        $selectedCode = $codes[strtoupper(trim((string) $country))] ?? null;

        if ($international) {
            $callingCode = self::matchingCallingCode($digits, $codes) ?? $selectedCode;
        } else {
            $callingCode = $selectedCode;
        }

        if (! is_string($callingCode) || $callingCode === '') {
            return $raw;
        }

        if (str_starts_with($digits, $callingCode)) {
            $national = substr($digits, strlen($callingCode));
        } else {
            $national = $digits;
        }

        $national = ltrim($national, '0');

        if ($national === '') {
            return $raw;
        }

        return '+'.$callingCode.'.'.$national;
    }

    /**
     * @param  array<string, string>  $codes
     */
    private static function matchingCallingCode(string $digits, array $codes): ?string
    {
        $callingCodes = array_values(array_unique(array_map('strval', $codes)));
        usort($callingCodes, fn (string $left, string $right): int => strlen($right) <=> strlen($left));

        foreach ($callingCodes as $callingCode) {
            if ($callingCode !== '' && str_starts_with($digits, $callingCode)) {
                return $callingCode;
            }
        }

        return null;
    }
}
