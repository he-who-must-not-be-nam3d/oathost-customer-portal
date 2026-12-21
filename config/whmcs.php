<?php

/*
| WHMCS connection settings. Server-side only: never pass these values to
| Blade or JavaScript.
*/
return [
    'driver' => env('WHMCS_DRIVER', env('APP_ENV') === 'local' ? 'fake' : 'live'),
    'demo_scenario' => env('WHMCS_DEMO_SCENARIO', 'active'),
    'url' => env('WHMCS_URL'),
    'api_identifier' => env('WHMCS_API_IDENTIFIER'),
    'api_secret' => env('WHMCS_API_SECRET'),
    'api_access_key' => env('WHMCS_API_ACCESS_KEY'),
    'hook_secret' => env('WHMCS_HOOK_SECRET'),
    'hook_time_tolerance_seconds' => (int) env('WHMCS_HOOK_TIME_TOLERANCE_SECONDS', 300),
    'pending_event_retry_minutes' => (int) env('WHMCS_PENDING_EVENT_RETRY_MINUTES', 10),
    'hook_event_retention_days' => (int) env('WHMCS_HOOK_EVENT_RETENTION_DAYS', 90),
    'connect_timeout' => (int) env('WHMCS_CONNECT_TIMEOUT', 5),
    'timeout' => (int) env('WHMCS_TIMEOUT', 15),
    'store_cache_seconds' => (int) env('WHMCS_STORE_CACHE_SECONDS', 300),
    'sync' => [
        'enabled' => (bool) env('WHMCS_SYNC_ENABLED', false),
        'reconcile_interval_hours' => (int) env('WHMCS_SYNC_RECONCILE_INTERVAL_HOURS', 24),
        'reconcile_batch_size' => (int) env('WHMCS_SYNC_RECONCILE_BATCH_SIZE', 100),
    ],
    'support_department_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('WHMCS_SUPPORT_DEPARTMENT_IDS', '')),
    ), static fn (int $id): bool => $id > 0)),
];
