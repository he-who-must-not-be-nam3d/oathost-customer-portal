<?php

return [
    'products' => [
        [
            'pid' => 11,
            'gid' => 1,
            'type' => 'hostingaccount',
            'name' => 'Business Hosting',
            'description' => '<p>High-performance hosting for growing websites.</p><ul><li>Daily backups</li><li>SSL included</li></ul>',
            'paytype' => 'recurring',
            'pricing' => [
                'USD' => [
                    'prefix' => '$',
                    'suffix' => ' USD',
                    'msetupfee' => '0.00',
                    'asetupfee' => '10.00',
                    'monthly' => '19.95',
                    'quarterly' => '-1.00',
                    'semiannually' => '-1.00',
                    'annually' => '199.50',
                    'biennially' => '-1.00',
                    'triennially' => '-1.00',
                ],
            ],
            'configoptions' => [
                'configoption' => [[
                    'id' => 1,
                    'name' => 'Backups',
                    'type' => 'dropdown',
                    'required' => false,
                    'options' => [
                        'option' => [
                            ['id' => 1, 'name' => 'Daily'],
                            ['id' => 2, 'name' => 'Weekly'],
                        ],
                    ],
                ]],
            ],
            'customfields' => [
                'customfield' => [[
                    'id' => 8,
                    'name' => 'Website purpose',
                    'description' => 'Tell us how you plan to use this service.',
                    'required' => '',
                ]],
            ],
        ],
        [
            'pid' => 14,
            'gid' => 1,
            'type' => 'hostingaccount',
            'name' => 'WordPress Hosting',
            'description' => 'Managed performance for WordPress sites.',
            'paytype' => 'recurring',
            'pricing' => [
                'USD' => [
                    'prefix' => '$',
                    'suffix' => ' USD',
                    'msetupfee' => '0.00',
                    'asetupfee' => '0.00',
                    'monthly' => '12.50',
                    'quarterly' => '-1.00',
                    'semiannually' => '-1.00',
                    'annually' => '125.00',
                    'biennially' => '-1.00',
                    'triennially' => '-1.00',
                ],
            ],
            'configoptions' => [],
            'customfields' => [],
        ],
    ],
    'tld_pricing' => [
        'com' => [
            'tld' => 'com',
            'register' => [1 => '14.95', 2 => '28.95'],
            'transfer' => [1 => '14.95'],
            'renew' => [1 => '14.95'],
        ],
        'net' => [
            'tld' => 'net',
            'register' => [1 => '16.95'],
            'transfer' => [1 => '16.95'],
            'renew' => [1 => '16.95'],
        ],
        'org' => [
            'tld' => 'org',
            'register' => [1 => '13.95'],
            'transfer' => [1 => '13.95'],
            'renew' => [1 => '13.95'],
        ],
    ],
];
