<?php

namespace Oathost\WhmcsPaymentAdapter;

use WHMCS\Config\Setting;

final class Config
{
    public static function secret(): string
    {
        if (! defined('OATHOST_PAYMENT_ADAPTER_SECRET')) {
            return '';
        }

        return trim((string) constant('OATHOST_PAYMENT_ADAPTER_SECRET'));
    }

    public static function secretConfigured(): bool
    {
        return self::secret() !== '';
    }

    public static function allowHttp(): bool
    {
        return defined('OATHOST_PAYMENT_ALLOW_HTTP')
            && constant('OATHOST_PAYMENT_ALLOW_HTTP') === true;
    }

    public static function timeTolerance(): int
    {
        if (! defined('OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE')) {
            return 300;
        }

        return max(30, min(900, (int) constant('OATHOST_PAYMENT_ADAPTER_TIME_TOLERANCE')));
    }

    public static function callbackBaseUrl(): string
    {
        $configured = defined('OATHOST_PAYMENT_CALLBACK_BASE_URL')
            ? (string) constant('OATHOST_PAYMENT_CALLBACK_BASE_URL')
            : '';

        $candidate = trim($configured);

        if ($candidate === '') {
            $candidate = trim(self::systemUrl());
        }

        if ($candidate === '') {
            return '';
        }

        return UrlPolicy::normalizeBaseUrl($candidate, self::allowHttp()) ?? '';
    }

    private static function systemUrl(): string
    {
        if (class_exists(Setting::class) && method_exists(Setting::class, 'getValue')) {
            try {
                $value = Setting::getValue('SystemURL');

                if (is_string($value) && trim($value) !== '') {
                    return $value;
                }
            } catch (\Throwable) {
            }
        }

        return is_array($GLOBALS['CONFIG'] ?? null) && is_string($GLOBALS['CONFIG']['SystemURL'] ?? null)
            ? $GLOBALS['CONFIG']['SystemURL']
            : '';
    }
}
