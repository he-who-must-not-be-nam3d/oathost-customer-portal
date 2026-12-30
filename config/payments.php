<?php

$rawPaystackChannels = trim((string) env('PAYSTACK_CHANNELS', ''));

if ($rawPaystackChannels === '') {
    $paystackChannels = [];
} elseif (str_starts_with($rawPaystackChannels, '[')) {
    $decodedChannels = json_decode($rawPaystackChannels, true);
    $paystackChannels = is_array($decodedChannels) ? $decodedChannels : [];
} else {
    $paystackChannels = explode(',', $rawPaystackChannels);
}

$paystackChannels = array_values(array_unique(array_filter(array_map(
    static function (mixed $channel): string {
        $channel = is_string($channel) ? strtolower(trim($channel)) : '';

        return preg_match('/^[a-z][a-z0-9_]{0,31}$/', $channel) === 1 ? $channel : '';
    },
    $paystackChannels,
))));

/*
| WHMCS payment adapter settings. The adapter URL and shared secret are
| server-side integration values. Gateway credentials belong in WHMCS only.
*/
return [
    'adapter' => [
        'url' => env('PAYMENT_ADAPTER_URL'),
        'secret' => env('PAYMENT_ADAPTER_SECRET'),
        'allow_http' => (bool) env('PAYMENT_ADAPTER_ALLOW_HTTP', false),
        'connect_timeout' => (int) env('PAYMENT_ADAPTER_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('PAYMENT_ADAPTER_TIMEOUT', 15),
    ],
    'paystack' => [
        'channels' => $paystackChannels,
    ],
    'return_path' => env('PAYMENT_RETURN_PATH', '/payments/return'),
    'cancel_path' => env('PAYMENT_CANCEL_PATH', '/payments/cancel'),
];
