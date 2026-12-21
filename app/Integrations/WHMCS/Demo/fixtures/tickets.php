<?php

$datetime = static fn (int $days, int $hour = 10, int $minute = 0): string => now()->addDays($days)->setTime($hour, $minute)->format('Y-m-d H:i:s');
$data = require __DIR__.'/active.php';

$data['tickets'] = [
    [
        'id' => 6001,
        'tid' => 'TKT-1042',
        'subject' => 'Cannot access hosting control panel',
        'status' => 'Open',
        'priority' => 'High',
        'deptid' => 2,
        'deptname' => 'Billing Support',
        'userid' => 1001,
        'date' => $datetime(-2, 14),
        'lastreply' => $datetime(-1, 11),
    ],
    [
        'id' => 6002,
        'tid' => 'TKT-1044',
        'subject' => 'Question about invoice upgrade',
        'status' => 'Answered',
        'priority' => 'Medium',
        'deptid' => 2,
        'deptname' => 'Billing Support',
        'userid' => 1001,
        'date' => $datetime(-1, 9),
        'lastreply' => $datetime(-1, 13),
    ],
    [
        'id' => 6003,
        'tid' => 'TKT-1019',
        'subject' => 'SSL certificate installed',
        'status' => 'Closed',
        'priority' => 'Low',
        'deptid' => 2,
        'deptname' => 'Billing Support',
        'userid' => 1001,
        'date' => $datetime(-20, 10),
        'lastreply' => $datetime(-19, 15),
    ],
];

$data['ticket_details'] = [
    6001 => $data['ticket_details'][6001],
    6002 => [
        'ticketid' => 6002,
        'userid' => 1001,
        'tid' => 'TKT-1044',
        'deptid' => 2,
        'deptname' => 'Billing Support',
        'subject' => 'Question about invoice upgrade',
        'status' => 'Answered',
        'priority' => 'Medium',
        'date' => $datetime(-1, 9),
        'lastreply' => $datetime(-1, 13),
        'replies' => [
            [
                'replyid' => 4,
                'name' => 'Alex Morgan',
                'email' => 'demo@oathost.test',
                'date' => $datetime(-1, 9),
                'message' => 'Can you confirm whether the upgrade invoice was applied to the correct service?',
                'admin' => false,
            ],
            [
                'replyid' => 5,
                'name' => 'Support Team',
                'email' => 'support@oathost.test',
                'date' => $datetime(-1, 13),
                'message' => 'Yes, the upgrade invoice is linked to demo-store.example. Let us know if you need anything else.',
                'admin' => true,
            ],
        ],
    ],
    6003 => $data['ticket_details'][6003],
];

return $data;
