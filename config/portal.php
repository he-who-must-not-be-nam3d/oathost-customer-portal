<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Portal brand
    |--------------------------------------------------------------------------
    |
    | Displayed in the sidebar, mobile navigation drawer and auth screens.
    |
    */

    'brand' => [
        'name' => env('PORTAL_BRAND_NAME', 'Oathost'),
    ],

    'setup_loader' => [
        'poll_interval_ms' => (int) env('PORTAL_SETUP_POLL_INTERVAL_MS', 3000),
        'timeout_seconds' => (int) env('PORTAL_SETUP_TIMEOUT_SECONDS', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Navigation
    |--------------------------------------------------------------------------
    |
    | Only named routes that already exist in the portal are listed. Each item
    | accepts a single route name for its link, one or more route patterns used
    | to resolve its active state, a Material Symbols icon name from
    | config/icons.php, and an optional badge identifier.
    |
    */

    'navigation' => [
        [
            'label' => 'Overview',
            'items' => [
                [
                    'label' => 'Dashboard',
                    'route' => 'dashboard',
                    'match' => ['dashboard'],
                    'icon' => 'dashboard',
                ],
            ],
        ],
        [
            'label' => 'Infrastructure',
            'items' => [
                [
                    'label' => 'My Services',
                    'route' => 'hosting.index',
                    'match' => ['hosting.*'],
                    'icon' => 'dns',
                ],
                [
                    'label' => 'My Domains',
                    'route' => 'domains.index',
                    'match' => ['domains.*'],
                    'icon' => 'language',
                ],
                [
                    'label' => 'Order Services',
                    'route' => 'store.index',
                    'match' => ['store.*'],
                    'icon' => 'add_shopping_cart',
                ],
                [
                    'label' => 'Order Domain',
                    'route' => 'domain-order.show',
                    'match' => ['domain-order.*'],
                    'icon' => 'language',
                ],
                [
                    'label' => 'Cart',
                    'route' => 'cart.index',
                    'match' => ['cart.*', 'checkout.*'],
                    'icon' => 'receipt_long',
                ],
            ],
        ],
        [
            'label' => 'Billing & Support',
            'items' => [
                [
                    'label' => 'Billing',
                    'route' => 'billing.invoices.index',
                    'match' => ['billing.invoices.*'],
                    'icon' => 'receipt_long',
                ],
                [
                    'label' => 'Payments',
                    'route' => 'payments.index',
                    'match' => ['payments.*'],
                    'icon' => 'payments',
                ],
                [
                    'label' => 'Support',
                    'route' => 'support.tickets.index',
                    'match' => ['support.tickets.*'],
                    'icon' => 'support_agent',
                ],
                [
                    'label' => 'Notifications',
                    'route' => 'notifications.index',
                    'match' => ['notifications.*'],
                    'icon' => 'notifications',
                    'badge' => 'notifications',
                ],
            ],
        ],
    ],

    'utility_navigation' => [
        [
            'label' => 'Account Settings',
            'route' => 'account.profile',
            'match' => ['account.profile', 'account.details.*', 'account.email.*', 'account.show'],
            'icon' => 'settings',
        ],
        [
            'label' => 'Security',
            'route' => 'account.security',
            'match' => ['account.security'],
            'icon' => 'shield',
        ],
    ],

];
