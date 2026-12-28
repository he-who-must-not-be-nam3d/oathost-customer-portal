<?php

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
    'return_path' => env('PAYMENT_RETURN_PATH', '/payments/return'),
    'cancel_path' => env('PAYMENT_CANCEL_PATH', '/payments/cancel'),
];
