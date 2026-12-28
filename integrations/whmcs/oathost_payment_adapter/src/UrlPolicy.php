<?php

namespace Oathost\WhmcsPaymentAdapter;

final class UrlPolicy
{
    private const MAX_URL_LENGTH = 2048;

    public static function isHttpUrl(string $url): bool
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

    public static function normalizeBaseUrl(string $url, bool $allowHttp): ?string
    {
        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if ($scheme !== 'https' && ! ($scheme === 'http' && $allowHttp)) {
            return null;
        }

        if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return rtrim($url, '/');
    }

    public static function isGatewaySlug(string $gateway): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_]{0,63}$/', $gateway) === 1;
    }
}
