<?php

return [
    'fresh_seconds' => (int) env('DASHBOARD_FRESH_SECONDS', 300),
    'retention_seconds' => (int) env('DASHBOARD_RETENTION_SECONDS', 86400),
    'lock_seconds' => (int) env('DASHBOARD_REFRESH_LOCK_SECONDS', 120),
    'unique_for_seconds' => (int) env('DASHBOARD_REFRESH_UNIQUE_SECONDS', 300),

    'limits' => [
        'hosting' => 25,
        'domains' => 25,
        'invoices' => 10,
        'payments' => 5,
        'tickets' => 10,
        'announcements' => 5,
    ],
];
