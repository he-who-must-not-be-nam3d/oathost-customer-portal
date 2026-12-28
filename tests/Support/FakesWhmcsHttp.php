<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

trait FakesWhmcsHttp
{
    protected function fakeWhmcsHttp(): void
    {
        $date = static fn (int $days): string => now()->addDays($days)->toDateString();
        $datetime = static fn (int $days, int $hour = 10, int $minute = 0): string => now()->addDays($days)->setTime($hour, $minute)->format('Y-m-d H:i:s');

        $customer = [
            'id' => 1001,
            'firstname' => 'Alex',
            'lastname' => 'Morgan',
            'fullname' => 'Alex Morgan',
            'companyname' => 'Morgan Studio',
            'email' => 'demo@oathost.test',
            'address1' => '12 Demo Street',
            'address2' => 'Suite 4',
            'city' => 'Austin',
            'state' => 'Texas',
            'postcode' => '78701',
            'country' => 'US',
            'phonenumber' => '+1.5125550100',
            'status' => 'Active',
            'currency_code' => 'USD',
            'credit' => '0.00',
            'datecreated' => $date(-420),
        ];

        $products = [
            [
                'id' => 2001,
                'productid' => 11,
                'name' => 'Business Hosting',
                'translated_name' => 'Business Hosting',
                'groupname' => 'Hosting',
                'domain' => 'demo-store.example',
                'status' => 'Active',
                'billingcycle' => 'Monthly',
                'nextduedate' => $date(12),
                'regdate' => $date(-240),
                'recurringamount' => '19.95',
                'amount' => '19.95',
                'serverid' => 2,
                'servername' => 'web-sg-01',
                'username' => 'demostore',
                'dedicatedip' => '203.0.113.20',
            ],
            [
                'id' => 2002,
                'productid' => 12,
                'name' => 'Starter Hosting',
                'translated_name' => 'Starter Hosting',
                'groupname' => 'Hosting',
                'domain' => 'portfolio.example',
                'status' => 'Active',
                'billingcycle' => 'Annually',
                'nextduedate' => $date(42),
                'regdate' => $date(-120),
                'recurringamount' => '79.00',
                'amount' => '79.00',
                'serverid' => 2,
                'servername' => 'web-sg-01',
                'username' => 'demoportfolio',
                'dedicatedip' => '203.0.113.20',
            ],
            [
                'id' => 2003,
                'productid' => 13,
                'name' => 'Staging Hosting',
                'translated_name' => 'Staging Hosting',
                'groupname' => 'Hosting',
                'domain' => 'staging.example',
                'status' => 'Active',
                'billingcycle' => 'Monthly',
                'nextduedate' => $date(5),
                'regdate' => $date(-60),
                'recurringamount' => '9.95',
                'amount' => '9.95',
                'serverid' => 3,
                'servername' => 'web-sg-02',
                'username' => 'demostaging',
                'dedicatedip' => '203.0.113.21',
            ],
        ];

        $domains = [
            [
                'id' => 3001,
                'domainname' => 'demo-store.example',
                'status' => 'Active',
                'registrar' => 'Demo Registrar',
                'registrationdate' => $date(-300),
                'expirydate' => $date(65),
                'nextduedate' => $date(8),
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
                'expirydate' => $date(120),
                'nextduedate' => $date(22),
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
                'expirydate' => $date(42),
                'nextduedate' => $date(42),
                'recurringamount' => '15.00',
                'donotrenew' => false,
                'ns1' => 'ns1.demo-registrar.example',
                'ns2' => 'ns2.demo-registrar.example',
            ],
        ];

        $invoices = [
            [
                'id' => 4001,
                'invoicenum' => 'INV-2026-1041',
                'date' => $date(-12),
                'duedate' => $date(-5),
                'subtotal' => '19.95',
                'tax' => '0.00',
                'credit' => '0.00',
                'total' => '19.95',
                'status' => 'Overdue',
                'currencycode' => 'USD',
            ],
            [
                'id' => 4002,
                'invoicenum' => 'INV-2026-1048',
                'date' => $date(-3),
                'duedate' => $date(7),
                'subtotal' => '15.00',
                'tax' => '0.00',
                'credit' => '0.00',
                'total' => '15.00',
                'status' => 'Unpaid',
                'currencycode' => 'USD',
            ],
            [
                'id' => 4005,
                'invoicenum' => 'INV-2026-1030',
                'date' => $date(-40),
                'duedate' => $date(-33),
                'subtotal' => '79.00',
                'tax' => '0.00',
                'credit' => '0.00',
                'total' => '79.00',
                'status' => 'Paid',
                'currencycode' => 'USD',
            ],
            [
                'id' => 4006,
                'invoicenum' => 'INV-2026-1022',
                'date' => $date(-70),
                'duedate' => $date(-63),
                'subtotal' => '39.90',
                'tax' => '0.00',
                'credit' => '0.00',
                'total' => '39.90',
                'status' => 'Paid',
                'currencycode' => 'USD',
            ],
        ];

        $invoiceDetails = [
            4001 => [
                'invoiceid' => 4001,
                'userid' => 1001,
                'invoicenum' => 'INV-2026-1041',
                'date' => $date(-12),
                'duedate' => $date(-5),
                'status' => 'Overdue',
                'subtotal' => '19.95',
                'credit' => '0.00',
                'tax' => '0.00',
                'taxrate' => '0.00',
                'total' => '19.95',
                'balance' => '19.95',
                'currencycode' => 'USD',
                'paymentmethod' => 'DemoPay',
                'items' => [
                    [
                        'id' => 1,
                        'type' => 'Hosting',
                        'relid' => 2001,
                        'description' => 'Business Hosting - Monthly',
                        'amount' => '19.95',
                        'taxed' => true,
                    ],
                ],
            ],
            4002 => [
                'invoiceid' => 4002,
                'userid' => 1001,
                'invoicenum' => 'INV-2026-1048',
                'date' => $date(-3),
                'duedate' => $date(7),
                'status' => 'Unpaid',
                'subtotal' => '15.00',
                'credit' => '0.00',
                'tax' => '0.00',
                'taxrate' => '0.00',
                'total' => '15.00',
                'balance' => '15.00',
                'currencycode' => 'USD',
                'paymentmethod' => 'DemoPay',
                'items' => [
                    [
                        'id' => 2,
                        'type' => 'Domain',
                        'relid' => 3001,
                        'description' => 'Domain renewal - demo-store.example',
                        'amount' => '15.00',
                        'taxed' => true,
                    ],
                ],
            ],
            4005 => [
                'invoiceid' => 4005,
                'userid' => 1001,
                'invoicenum' => 'INV-2026-1030',
                'date' => $date(-40),
                'duedate' => $date(-33),
                'status' => 'Paid',
                'total' => '79.00',
                'balance' => '0.00',
                'currencycode' => 'USD',
                'items' => [
                    [
                        'id' => 3,
                        'type' => 'Hosting',
                        'relid' => 2002,
                        'description' => 'Starter Hosting - Annually',
                        'amount' => '79.00',
                        'taxed' => true,
                    ],
                ],
            ],
            4006 => [
                'invoiceid' => 4006,
                'userid' => 1001,
                'invoicenum' => 'INV-2026-1022',
                'date' => $date(-70),
                'duedate' => $date(-63),
                'status' => 'Paid',
                'total' => '39.90',
                'balance' => '0.00',
                'currencycode' => 'USD',
                'items' => [
                    [
                        'id' => 4,
                        'type' => 'Hosting',
                        'relid' => 2001,
                        'description' => 'Business Hosting - Monthly (2 cycles)',
                        'amount' => '39.90',
                        'taxed' => true,
                    ],
                ],
            ],
        ];

        $orders = [
            [
                'id' => 7001,
                'userid' => 1001,
                'status' => 'Pending',
                'invoiceid' => 4007,
                'date' => $datetime(0, 9, 30),
            ],
        ];

        $transactions = [
            [
                'id' => 5002,
                'userid' => 1001,
                'invoiceid' => 4005,
                'gateway' => 'DemoPay',
                'date' => $datetime(-33, 9, 15),
                'description' => 'Invoice Payment - INV-2026-1030',
                'amountin' => '79.00',
                'fees' => '0.00',
                'amountout' => '0.00',
            ],
            [
                'id' => 5001,
                'userid' => 1001,
                'invoiceid' => 4006,
                'gateway' => 'DemoPay',
                'date' => $datetime(-63, 9, 15),
                'description' => 'Invoice Payment - INV-2026-1022',
                'amountin' => '39.90',
                'fees' => '0.00',
                'amountout' => '0.00',
            ],
        ];

        $tickets = [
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

        $ticketDetails = [
            6001 => [
                'ticketid' => 6001,
                'userid' => 1001,
                'tid' => 'TKT-1042',
                'deptid' => 2,
                'deptname' => 'Billing Support',
                'subject' => 'Cannot access hosting control panel',
                'status' => 'Open',
                'priority' => 'High',
                'date' => $datetime(-2, 14),
                'lastreply' => $datetime(-1, 11),
                'notes' => [
                    'note' => [[
                        'noteid' => 1,
                        'date' => $datetime(-1, 10),
                        'message' => 'Private staff note; must never appear in the customer portal.',
                        'admin' => 'Demo Admin',
                    ]],
                ],
                'replies' => [
                    'reply' => [
                        [
                            'replyid' => 1,
                            'name' => 'Alex Morgan',
                            'email' => 'demo@oathost.test',
                            'date' => $datetime(-2, 14),
                            'message' => 'I cannot sign in to the hosting control panel for demo-store.example. Please check the account.',
                            'admin' => false,
                        ],
                        [
                            'replyid' => 2,
                            'name' => 'Support Team',
                            'email' => 'support@oathost.test',
                            'date' => $datetime(-1, 11),
                            'message' => 'Thanks for reporting this. We are checking the hosting node and will update you shortly.',
                            'admin' => true,
                        ],
                    ],
                ],
            ],
            6003 => [
                'ticketid' => 6003,
                'userid' => 1001,
                'tid' => 'TKT-1019',
                'deptid' => 2,
                'deptname' => 'Billing Support',
                'subject' => 'SSL certificate installed',
                'status' => 'Closed',
                'priority' => 'Low',
                'date' => $datetime(-20, 10),
                'lastreply' => $datetime(-19, 15),
                'replies' => [
                    'reply' => [[
                        'replyid' => 3,
                        'name' => 'Support Team',
                        'email' => 'support@oathost.test',
                        'date' => $datetime(-19, 15),
                        'message' => 'The certificate has been installed and the site is serving HTTPS correctly. Closing this ticket.',
                        'admin' => true,
                    ]],
                ],
            ],
        ];

        $announcements = [
            [
                'id' => 7001,
                'title' => 'Planned maintenance window',
                'announcement' => '<p>Our shared hosting platform will receive a routine maintenance update this weekend.</p><ul><li>Expected impact: a short, intermittent interruption.</li><li>No action is required from you.</li></ul>',
                'date' => $datetime(-1, 9),
                'published' => '1',
            ],
            [
                'id' => 7002,
                'title' => 'New customer portal features',
                'announcement' => '<p>You can now review your services, domains, invoices and support tickets from the dashboard.</p>',
                'date' => $datetime(-4, 12),
                'published' => '1',
            ],
        ];

        $catalog = [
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

        $list = static function (string $key, string $singular, array $records, int $limit = 25): array {
            $records = array_slice($records, 0, max(1, min($limit, 100)));

            return [
                'result' => 'success',
                'totalresults' => count($records),
                $key => [$singular => $records],
            ];
        };

        $filterRecords = static function (array $records, array $parameters, string $idParameter) use ($customer): array {
            if (isset($parameters['clientid']) && (int) $parameters['clientid'] !== $customer['id']) {
                return [];
            }

            if (! isset($parameters[$idParameter])) {
                return $records;
            }

            $recordId = (int) $parameters[$idParameter];

            return array_values(array_filter(
                $records,
                static fn (array $record): bool => (int) ($record['id'] ?? 0) === $recordId,
            ));
        };

        $productsResponse = static function (array $parameters) use ($catalog, $list): array {
            $items = $catalog['products'];

            if (isset($parameters['pid'])) {
                $ids = array_map('intval', explode(',', (string) $parameters['pid']));
                $items = array_values(array_filter(
                    $items,
                    static fn (array $product): bool => in_array((int) $product['pid'], $ids, true),
                ));
            }

            if (isset($parameters['gid'])) {
                $groupId = (int) $parameters['gid'];
                $items = array_values(array_filter(
                    $items,
                    static fn (array $product): bool => (int) $product['gid'] === $groupId,
                ));
            }

            return $list('products', 'product', $items, (int) ($parameters['limitnum'] ?? 100));
        };

        $tldResponse = static function (array $parameters) use ($customer, $catalog): array {
            if (isset($parameters['clientid']) && (int) $parameters['clientid'] !== $customer['id']) {
                return ['result' => 'success', 'pricing' => []];
            }

            return [
                'result' => 'success',
                'currency' => ['code' => 'USD', 'prefix' => '$', 'suffix' => ' USD'],
                'pricing' => $catalog['tld_pricing'],
            ];
        };

        $invoicesResponse = static function (array $parameters) use ($customer, $invoices): array {
            if (isset($parameters['userid']) && (int) $parameters['userid'] !== $customer['id']) {
                return [
                    'result' => 'success',
                    'totalresults' => 0,
                    'startnumber' => max(0, (int) ($parameters['limitstart'] ?? 0)),
                    'invoices' => ['invoice' => []],
                ];
            }

            $items = $invoices;

            if (isset($parameters['status']) && $parameters['status'] !== '') {
                $status = strtolower((string) $parameters['status']);
                $items = array_values(array_filter(
                    $items,
                    static fn (array $invoice): bool => strtolower((string) $invoice['status']) === $status,
                ));
            }

            if (($parameters['orderby'] ?? null) === 'duedate') {
                $descending = strtolower((string) ($parameters['order'] ?? 'asc')) === 'desc';
                usort($items, static function (array $left, array $right) use ($descending): int {
                    $comparison = strcmp((string) $left['duedate'], (string) $right['duedate']);

                    return $descending ? -$comparison : $comparison;
                });
            }

            if (($parameters['orderby'] ?? null) === 'id') {
                $descending = strtolower((string) ($parameters['order'] ?? 'asc')) === 'desc';
                usort($items, static function (array $left, array $right) use ($descending): int {
                    $comparison = (int) $left['id'] <=> (int) $right['id'];

                    return $descending ? -$comparison : $comparison;
                });
            }

            $offset = max(0, (int) ($parameters['limitstart'] ?? 0));
            $limit = max(1, min((int) ($parameters['limitnum'] ?? 10), 100));

            return [
                'result' => 'success',
                'totalresults' => count($items),
                'startnumber' => $offset,
                'invoices' => ['invoice' => array_slice($items, $offset, $limit)],
            ];
        };

        $invoiceResponse = static function (array $parameters) use ($invoiceDetails): array {
            $invoice = $invoiceDetails[(int) ($parameters['invoiceid'] ?? 0)] ?? null;

            if (! is_array($invoice)) {
                return ['result' => 'error', 'message' => 'Invoice Not Found'];
            }

            return ['result' => 'success', ...$invoice];
        };

        $ticketsResponse = static function (array $parameters) use ($customer, &$tickets, $list): array {
            if ((int) ($parameters['clientid'] ?? 0) !== $customer['id']) {
                return ['result' => 'success', 'totalresults' => 0, 'tickets' => ['ticket' => []]];
            }

            $items = $tickets;
            $status = (string) ($parameters['status'] ?? '');

            if ($status === 'All Active Tickets') {
                $items = array_values(array_filter(
                    $items,
                    static fn (array $ticket): bool => strtolower((string) $ticket['status']) !== 'closed',
                ));
            } elseif ($status !== '') {
                $items = array_values(array_filter(
                    $items,
                    static fn (array $ticket): bool => strtolower((string) $ticket['status']) === strtolower($status),
                ));
            }

            usort(
                $items,
                static fn (array $left, array $right): int => strcmp((string) $right['lastreply'], (string) $left['lastreply']),
            );

            return $list('tickets', 'ticket', $items, (int) ($parameters['limitnum'] ?? 10));
        };

        $ticketResponse = static function (array $parameters) use (&$ticketDetails): array {
            $ticket = $ticketDetails[(int) ($parameters['ticketid'] ?? 0)] ?? null;

            if (! is_array($ticket)) {
                return ['result' => 'error', 'message' => 'Ticket Not Found'];
            }

            return ['result' => 'success', ...$ticket];
        };

        $nextTicketId = 6004;
        $nextReplyId = 10;

        $openTicketResponse = static function (array $parameters) use ($customer, &$tickets, &$ticketDetails, &$nextTicketId, &$nextReplyId): array {
            $clientId = (int) ($parameters['clientid'] ?? 0);
            $departmentId = (int) ($parameters['deptid'] ?? 0);

            if ($clientId !== $customer['id'] || ! in_array($departmentId, [1, 2], true)) {
                return ['result' => 'error', 'message' => 'Invalid customer or support department'];
            }

            $ticketId = $nextTicketId++;
            $ticketNumber = 'TKT-'.$ticketId;
            $date = now()->format('Y-m-d H:i:s');
            $departmentName = $departmentId === 1 ? 'General Support' : 'Billing Support';
            $message = (string) ($parameters['message'] ?? '');
            $subject = (string) ($parameters['subject'] ?? '');
            $priority = (string) ($parameters['priority'] ?? 'Medium');
            $replyId = $nextReplyId++;

            $ticketDetails[$ticketId] = [
                'ticketid' => $ticketId,
                'userid' => $clientId,
                'tid' => $ticketNumber,
                'deptid' => $departmentId,
                'deptname' => $departmentName,
                'subject' => $subject,
                'status' => 'Open',
                'priority' => $priority,
                'date' => $date,
                'lastreply' => $date,
                'notes' => [
                    'note' => [[
                        'noteid' => 1,
                        'date' => $date,
                        'message' => 'Private staff note; must never appear in the customer portal.',
                        'admin' => 'Demo Admin',
                    ]],
                ],
                'replies' => [
                    'reply' => [[
                        'replyid' => $replyId,
                        'requestor_name' => $customer['fullname'],
                        'requestor_type' => 'Owner',
                        'date' => $date,
                        'message' => $message,
                        'admin' => '',
                    ]],
                ],
            ];

            $tickets[] = [
                'id' => $ticketId,
                'tid' => $ticketNumber,
                'subject' => $subject,
                'status' => 'Open',
                'priority' => $priority,
                'deptid' => $departmentId,
                'deptname' => $departmentName,
                'userid' => $clientId,
                'date' => $date,
                'lastreply' => $date,
            ];

            return ['result' => 'success', 'id' => $ticketId, 'tid' => $ticketNumber];
        };

        $replyTicketResponse = static function (array $parameters) use ($customer, &$tickets, &$ticketDetails, &$nextReplyId): array {
            $clientId = (int) ($parameters['clientid'] ?? 0);
            $ticketId = (int) ($parameters['ticketid'] ?? 0);
            $ticket = $ticketDetails[$ticketId] ?? null;

            if ($clientId !== $customer['id'] || ! is_array($ticket) || (int) ($ticket['userid'] ?? 0) !== $clientId || strcasecmp((string) ($ticket['status'] ?? ''), 'Closed') === 0) {
                return ['result' => 'error', 'message' => 'Ticket ID not found or closed'];
            }

            $date = now()->format('Y-m-d H:i:s');
            $ticket['replies']['reply'][] = [
                'replyid' => $nextReplyId++,
                'requestor_name' => $customer['fullname'],
                'requestor_type' => 'Owner',
                'date' => $date,
                'message' => (string) ($parameters['message'] ?? ''),
                'admin' => '',
            ];
            $ticket['status'] = 'Customer-Reply';
            $ticket['lastreply'] = $date;
            $ticketDetails[$ticketId] = $ticket;

            foreach ($tickets as &$summary) {
                if ((int) ($summary['id'] ?? 0) === $ticketId) {
                    $summary['status'] = 'Customer-Reply';
                    $summary['lastreply'] = $date;
                }
            }
            unset($summary);

            return ['result' => 'success'];
        };

        $addOrderResponse = static function (array $parameters) use ($customer): array {
            if ((int) ($parameters['clientid'] ?? 0) !== $customer['id']) {
                return ['result' => 'error', 'message' => 'Client ID not found'];
            }

            if (trim((string) ($parameters['paymentmethod'] ?? '')) === '') {
                return ['result' => 'error', 'message' => 'Payment method is required'];
            }

            $pids = $parameters['pid'] ?? [];
            $cycles = $parameters['billingcycle'] ?? [];
            $domains = $parameters['domain'] ?? [];

            if (! is_array($pids)
                || ! is_array($cycles)
                || ! is_array($domains)
                || ($pids === [] && $domains === [])
                || ($pids !== [] && count($pids) !== count($cycles))) {
                return ['result' => 'error', 'message' => 'Invalid order items'];
            }

            if ($domains !== [] && (
                ! is_array($parameters['domaintype'] ?? null)
                || ! is_array($parameters['regperiod'] ?? null)
                || count($domains) !== count($parameters['domaintype'])
                || count($domains) !== count($parameters['regperiod'])
            )) {
                return ['result' => 'error', 'message' => 'Invalid domain order items'];
            }

            return ['result' => 'success', 'orderid' => 7001, 'invoiceid' => 4007];
        };

        $acceptOrderResponse = static function (array $parameters): array {
            if ((int) ($parameters['orderid'] ?? 0) <= 0) {
                return ['result' => 'error', 'message' => 'Order ID not found'];
            }

            return ['result' => 'success'];
        };

        $updateTicketResponse = static function (array $parameters) use (&$tickets, &$ticketDetails): array {
            $ticketId = (int) ($parameters['ticketid'] ?? 0);

            if (! isset($ticketDetails[$ticketId])) {
                return ['result' => 'error', 'message' => 'Ticket Not Found'];
            }

            if (isset($parameters['status'])) {
                $ticketDetails[$ticketId]['status'] = (string) $parameters['status'];

                foreach ($tickets as &$summary) {
                    if ((int) ($summary['id'] ?? 0) === $ticketId) {
                        $summary['status'] = (string) $parameters['status'];
                    }
                }
                unset($summary);
            }

            return ['result' => 'success'];
        };

        $domainNameserversResponse = static function (array $parameters) use (&$domains): array {
            $domainId = (int) ($parameters['domainid'] ?? 0);
            $index = null;

            foreach ($domains as $i => $domain) {
                if ((int) ($domain['id'] ?? 0) === $domainId) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                return ['result' => 'error', 'message' => 'Domain Not Found'];
            }

            if (trim((string) ($parameters['ns1'] ?? '')) === '' || trim((string) ($parameters['ns2'] ?? '')) === '') {
                return ['result' => 'error', 'message' => 'Nameserver 1 and 2 are required'];
            }

            for ($i = 1; $i <= 5; $i++) {
                $key = 'ns'.$i;

                if (isset($parameters[$key]) && trim((string) $parameters[$key]) !== '') {
                    $domains[$index][$key] = strtolower(trim((string) $parameters[$key]));
                } else {
                    unset($domains[$index][$key]);
                }
            }

            return ['result' => 'success'];
        };

        $updateDomainResponse = static function (array $parameters) use (&$domains): array {
            $domainId = (int) ($parameters['domainid'] ?? 0);
            $index = null;

            foreach ($domains as $i => $domain) {
                if ((int) ($domain['id'] ?? 0) === $domainId) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                return ['result' => 'error', 'message' => 'Domain Not Found'];
            }

            if (array_key_exists('donotrenew', $parameters)) {
                $domains[$index]['donotrenew'] = filter_var($parameters['donotrenew'], FILTER_VALIDATE_BOOLEAN);
            }

            return ['result' => 'success'];
        };

        Http::fake(function (Request $request) use ($customer, $products, &$domains, $orders, $transactions, $announcements, $list, $filterRecords, $productsResponse, $tldResponse, $invoicesResponse, $invoiceResponse, $ticketsResponse, $ticketResponse, $openTicketResponse, $replyTicketResponse, $addOrderResponse, $acceptOrderResponse, $updateTicketResponse, $domainNameserversResponse, $updateDomainResponse): PromiseInterface {
            $parameters = $request->data();
            $action = (string) ($parameters['action'] ?? '');

            $response = match ($action) {
                'GetClientsDetails' => [
                    'result' => 'success',
                    'client' => $customer,
                    'clientid' => $customer['id'],
                ],
                'GetClientsProducts' => $list(
                    'products',
                    'product',
                    $filterRecords($products, $parameters, 'serviceid'),
                    (int) ($parameters['limitnum'] ?? 25),
                ),
                'GetClientsDomains' => $list(
                    'domains',
                    'domain',
                    $filterRecords($domains, $parameters, 'domainid'),
                    (int) ($parameters['limitnum'] ?? 25),
                ),
                'GetProducts' => $productsResponse($parameters),
                'GetTLDPricing' => $tldResponse($parameters),
                'DomainWhois' => [
                    'result' => 'success',
                    'status' => str_contains(strtolower((string) ($parameters['domain'] ?? '')), 'taken') ? 'unavailable' : 'available',
                    'whois' => '',
                ],
                'GetInvoices' => $invoicesResponse($parameters),
                'GetInvoice' => $invoiceResponse($parameters),
                'GetOrders' => $list('orders', 'order', $filterRecords($orders, $parameters, 'id')),
                'GetTransactions' => $list(
                    'transactions',
                    'transaction',
                    $filterRecords($transactions, $parameters, 'transactionid'),
                    (int) ($parameters['limitnum'] ?? 100),
                ),
                'GetPaymentMethods' => [
                    'result' => 'success',
                    'totalresults' => 3,
                    'paymentmethods' => ['paymentmethod' => [
                        ['module' => 'paypal', 'displayname' => 'PayPal'],
                        ['module' => 'authorize', 'displayname' => 'Credit Card'],
                        ['module' => 'banktransfer', 'displayname' => 'Bank Transfer'],
                    ]],
                ],
                'GetTickets' => $ticketsResponse($parameters),
                'GetTicket' => $ticketResponse($parameters),
                'GetSupportDepartments' => [
                    'result' => 'success',
                    'totalresults' => 2,
                    'departments' => ['department' => [
                        ['id' => 1, 'name' => 'General Support', 'awaitingreply' => 0, 'opentickets' => 1],
                        ['id' => 2, 'name' => 'Billing Support', 'awaitingreply' => 0, 'opentickets' => 0],
                    ]],
                ],
                'OpenTicket' => $openTicketResponse($parameters),
                'AddTicketReply' => $replyTicketResponse($parameters),
                'UpdateTicket' => $updateTicketResponse($parameters),
                'AddOrder' => $addOrderResponse($parameters),
                'AcceptOrder' => $acceptOrderResponse($parameters),
                'DomainUpdateNameservers' => $domainNameserversResponse($parameters),
                'UpdateClientDomain' => $updateDomainResponse($parameters),
                'GetAnnouncements' => $list(
                    'announcements',
                    'announcement',
                    $announcements,
                    (int) ($parameters['limitnum'] ?? 5),
                ),
                'AddClient', 'UpdateClient' => ['result' => 'success', 'clientid' => $customer['id']],
                default => ['result' => 'error', 'message' => 'Unsupported WHMCS action: '.$action],
            };

            return Http::response($response);
        });
    }
}
