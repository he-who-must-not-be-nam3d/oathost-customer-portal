<?php

$date = static fn (int $days): string => now()->addDays($days)->toDateString();
$data = require __DIR__.'/active.php';

$data['domains'] = [
    [
        'id' => 3001,
        'domainname' => 'demo-store.example',
        'status' => 'Active',
        'registrar' => 'Demo Registrar',
        'registrationdate' => $date(-300),
        'expirydate' => $date(59),
        'nextduedate' => $date(2),
        'recurringamount' => '15.00',
        'donotrenew' => false,
        'ns1' => 'ns1.demo-registrar.example',
        'ns2' => 'ns2.demo-registrar.example',
    ],
    [
        'id' => 3002,
        'domainname' => 'portfolio.example',
        'status' => 'Active',
        'registrar' => 'Demo Registrar',
        'registrationdate' => $date(-280),
        'expirydate' => $date(104),
        'nextduedate' => $date(6),
        'recurringamount' => '15.00',
        'donotrenew' => false,
        'ns1' => 'ns1.demo-registrar.example',
        'ns2' => 'ns2.demo-registrar.example',
    ],
    [
        'id' => 3003,
        'domainname' => 'staging.example',
        'status' => 'Active',
        'registrar' => 'Demo Registrar',
        'registrationdate' => $date(-180),
        'expirydate' => $date(14),
        'nextduedate' => $date(14),
        'recurringamount' => '15.00',
        'donotrenew' => false,
        'ns1' => 'ns1.demo-registrar.example',
        'ns2' => 'ns2.demo-registrar.example',
    ],
];

return $data;
