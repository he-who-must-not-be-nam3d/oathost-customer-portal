<?php

namespace App\Integrations\WHMCS;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class FakeWhmcsApi implements WhmcsApiContract
{
    private const SCENARIOS = [
        'active',
        'empty',
        'suspended',
        'billing',
        'renewals',
        'tickets',
        'error',
        'unavailable',
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $fixtures = [];

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function call(string $action, array $parameters = []): Response
    {
        $scenario = $this->scenario();

        if ($scenario === 'unavailable') {
            throw WhmcsApiException::fromConnectionFailure(
                $action,
                new RuntimeException('The demo WHMCS service is unavailable.'),
            );
        }

        if ($scenario === 'error') {
            return $this->response([
                'result' => 'error',
                'message' => 'The demo WHMCS API returned an error.',
            ]);
        }

        return $this->response($this->responseFor($action, $parameters));
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function callOrFail(string $action, array $parameters = []): array
    {
        $response = $this->call($action, $parameters);
        $data = $response->json();

        if (! $response->successful() || ! is_array($data)) {
            throw new WhmcsApiException(sprintf('WHMCS %s returned HTTP %d.', $action, $response->status()));
        }

        if (($data['result'] ?? null) !== 'success') {
            throw WhmcsApiException::fromResponse($data, $action);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>|null
     */
    public function callOrNull(string $action, array $parameters = []): ?array
    {
        $response = $this->call($action, $parameters);
        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || ($data['result'] ?? null) !== 'success') {
            return null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $client
     */
    public function addClient(array $client): int
    {
        $data = $this->callOrFail('AddClient', $client);

        if (! isset($data['clientid']) || ! is_numeric($data['clientid'])) {
            throw new RuntimeException('WHMCS AddClient response did not contain a client ID.');
        }

        return (int) $data['clientid'];
    }

    public function findClientIdByEmail(string $email): ?int
    {
        $data = $this->callOrNull('GetClientsDetails', ['email' => $email]);
        $client = $data['client'] ?? null;

        if (! is_array($client)) {
            return null;
        }

        $id = $client['id'] ?? $client['client_id'] ?? $client['clientid'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function responseFor(string $action, array $parameters): array
    {
        $data = $this->fixture($this->scenario());

        return match ($action) {
            'GetClientsDetails' => [
                'result' => 'success',
                'client' => $data['customer'],
                'clientid' => $data['customer']['id'],
            ],
            'GetClientsProducts' => $this->listResponse(
                'products',
                'product',
                $this->filterCustomerRecords($data['products'], $data, $parameters, 'serviceid'),
                (int) ($parameters['limitnum'] ?? 25),
            ),
            'GetClientsDomains' => $this->listResponse(
                'domains',
                'domain',
                $this->filterCustomerRecords($data['domains'], $data, $parameters, 'domainid'),
                (int) ($parameters['limitnum'] ?? 25),
            ),
            'GetProducts' => $this->productListResponse($parameters),
            'GetTLDPricing' => $this->tldPricingResponse($data, $parameters),
            'GetInvoices' => $this->invoicesResponse($data, $parameters),
            'GetInvoice' => $this->invoiceDetailResponse($data, $parameters),
            'GetOrders' => $this->ordersResponse($data, $parameters),
            'GetTransactions' => $this->listResponse(
                'transactions',
                'transaction',
                $this->filterCustomerRecords($data['transactions'], $data, $parameters, 'transactionid'),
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
            'GetTickets' => $this->ticketsResponse($data, $parameters),
            'GetTicket' => $this->ticketDetailResponse($data, $parameters),
            'GetSupportDepartments' => [
                'result' => 'success',
                'totalresults' => 2,
                'departments' => ['department' => [
                    ['id' => 1, 'name' => 'General Support', 'awaitingreply' => 0, 'opentickets' => 1],
                    ['id' => 2, 'name' => 'Billing Support', 'awaitingreply' => 0, 'opentickets' => 0],
                ]],
            ],
            'OpenTicket' => $this->openTicketResponse($data, $parameters),
            'AddTicketReply' => $this->addTicketReplyResponse($data, $parameters),
            'GetTicketAttachment' => $this->ticketAttachmentResponse($data, $parameters),
            'GetAnnouncements' => $this->listResponse(
                'announcements',
                'announcement',
                $data['announcements'],
                (int) ($parameters['limitnum'] ?? 5),
            ),
            'AddClient' => [
                'result' => 'success',
                'clientid' => $data['customer']['id'],
            ],
            'UpdateClient' => [
                'result' => 'success',
                'clientid' => $data['customer']['id'],
            ],
            default => [
                'result' => 'error',
                'message' => sprintf('Unsupported demo WHMCS action [%s].', $action),
            ],
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array<string, mixed>
     */
    private function listResponse(string $key, string $singular, array $records, int $limit): array
    {
        $records = array_slice($records, 0, max(1, min($limit, 100)));

        return [
            'result' => 'success',
            'totalresults' => count($records),
            $key => [$singular => $records],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<int, array<string, mixed>>
     */
    private function filterCustomerRecords(array $records, array $data, array $parameters, string $idParameter): array
    {
        if (isset($parameters['clientid']) && (int) $parameters['clientid'] !== (int) $data['customer']['id']) {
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
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function invoicesResponse(array $data, array $parameters): array
    {
        if (isset($parameters['userid']) && (int) $parameters['userid'] !== (int) $data['customer']['id']) {
            return [
                'result' => 'success',
                'totalresults' => 0,
                'startnumber' => max(0, (int) ($parameters['limitstart'] ?? 0)),
                'invoices' => ['invoice' => []],
            ];
        }

        $invoices = $data['invoices'];

        if (isset($parameters['status']) && $parameters['status'] !== '') {
            $status = strtolower((string) $parameters['status']);
            $invoices = array_values(array_filter(
                $invoices,
                static fn (array $invoice): bool => strtolower((string) $invoice['status']) === $status,
            ));
        }

        if (($parameters['orderby'] ?? null) === 'duedate') {
            $descending = strtolower((string) ($parameters['order'] ?? 'asc')) === 'desc';

            usort($invoices, static function (array $left, array $right) use ($descending): int {
                $comparison = strcmp((string) $left['duedate'], (string) $right['duedate']);

                return $descending ? -$comparison : $comparison;
            });
        }

        if (($parameters['orderby'] ?? null) === 'id') {
            $descending = strtolower((string) ($parameters['order'] ?? 'asc')) === 'desc';
            usort($invoices, static function (array $left, array $right) use ($descending): int {
                $comparison = (int) $left['id'] <=> (int) $right['id'];

                return $descending ? -$comparison : $comparison;
            });
        }

        $offset = max(0, (int) ($parameters['limitstart'] ?? 0));
        $limit = max(1, min((int) ($parameters['limitnum'] ?? 10), 100));

        return [
            'result' => 'success',
            'totalresults' => count($invoices),
            'startnumber' => $offset,
            'invoices' => ['invoice' => array_slice($invoices, $offset, $limit)],
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function productListResponse(array $parameters): array
    {
        $catalog = $this->catalogFixture();
        $products = $catalog['products'];

        if (isset($parameters['pid'])) {
            $ids = array_map('intval', explode(',', (string) $parameters['pid']));
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => in_array((int) $product['pid'], $ids, true),
            ));
        }

        if (isset($parameters['gid'])) {
            $groupId = (int) $parameters['gid'];
            $products = array_values(array_filter(
                $products,
                static fn (array $product): bool => (int) $product['gid'] === $groupId,
            ));
        }

        return $this->listResponse('products', 'product', $products, (int) ($parameters['limitnum'] ?? 100));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function tldPricingResponse(array $data, array $parameters): array
    {
        if (isset($parameters['clientid']) && (int) $parameters['clientid'] !== (int) $data['customer']['id']) {
            return ['result' => 'success', 'pricing' => []];
        }

        return [
            'result' => 'success',
            'currency' => ['code' => 'USD', 'prefix' => '$', 'suffix' => ' USD'],
            'pricing' => $this->catalogFixture()['tld_pricing'],
        ];
    }

    /**
     * @return array{products: array<int, array<string, mixed>>, tld_pricing: array<string, array<string, mixed>>}
     */
    private function catalogFixture(): array
    {
        $catalog = require __DIR__.'/Demo/fixtures/catalog.php';

        if (! is_array($catalog) || ! is_array($catalog['products'] ?? null) || ! is_array($catalog['tld_pricing'] ?? null)) {
            throw new InvalidArgumentException('Invalid WHMCS demo catalog fixture.');
        }

        return $catalog;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function invoiceDetailResponse(array $data, array $parameters): array
    {
        $invoiceId = (int) ($parameters['invoiceid'] ?? 0);
        $invoice = $data['invoice_details'][$invoiceId] ?? null;

        if (! is_array($invoice)) {
            return [
                'result' => 'error',
                'message' => 'Invoice Not Found',
            ];
        }

        return ['result' => 'success', ...$invoice];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function ordersResponse(array $data, array $parameters): array
    {
        if (isset($parameters['userid']) && (int) $parameters['userid'] !== (int) $data['customer']['id']) {
            return ['result' => 'success', 'totalresults' => 0, 'orders' => ['order' => []]];
        }

        $orders = [
            ['id' => 8001, 'userid' => 1001, 'status' => 'Active', 'invoiceid' => 4005, 'date' => now()->subDays(40)->toDateTimeString()],
            ['id' => 8002, 'userid' => 1001, 'status' => 'Pending', 'invoiceid' => 4002, 'date' => now()->subDays(3)->toDateTimeString()],
        ];

        if (isset($parameters['id'])) {
            $orderId = (int) $parameters['id'];
            $orders = array_values(array_filter($orders, static fn (array $order): bool => (int) $order['id'] === $orderId));
        }

        return $this->listResponse('orders', 'order', $orders, (int) ($parameters['limitnum'] ?? 25));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function ticketsResponse(array $data, array $parameters): array
    {
        $clientId = (int) ($parameters['clientid'] ?? 0);

        if ($clientId !== (int) $data['customer']['id']) {
            return ['result' => 'success', 'totalresults' => 0, 'tickets' => ['ticket' => []]];
        }

        $state = $this->ticketState($data, $clientId);
        $stateTickets = [];

        foreach ($state['tickets'] as $ticket) {
            $stateTickets[(int) ($ticket['id'] ?? 0)] = $ticket;
        }

        $tickets = [];

        foreach ($data['tickets'] as $ticket) {
            $ticketId = (int) ($ticket['id'] ?? 0);
            $details = $state['details'][$ticketId] ?? null;

            if (is_array($details)) {
                $ticket['status'] = $details['status'] ?? $ticket['status'];
                $ticket['lastreply'] = $details['lastreply'] ?? $ticket['lastreply'];
            }

            $tickets[] = $stateTickets[$ticketId] ?? $ticket;
            unset($stateTickets[$ticketId]);
        }

        $tickets = array_merge($tickets, array_values($stateTickets));
        $status = (string) ($parameters['status'] ?? '');

        if ($status === 'All Active Tickets') {
            $tickets = array_values(array_filter(
                $tickets,
                static fn (array $ticket): bool => strtolower((string) $ticket['status']) !== 'closed',
            ));
        } elseif ($status !== '') {
            $tickets = array_values(array_filter(
                $tickets,
                static fn (array $ticket): bool => strtolower((string) $ticket['status']) === strtolower($status),
            ));
        }

        usort(
            $tickets,
            static fn (array $left, array $right): int => strcmp((string) $right['lastreply'], (string) $left['lastreply']),
        );

        return $this->listResponse(
            'tickets',
            'ticket',
            $tickets,
            (int) ($parameters['limitnum'] ?? 10),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function ticketDetailResponse(array $data, array $parameters): array
    {
        $ticketId = (int) ($parameters['ticketid'] ?? 0);
        $state = $this->ticketState($data, (int) $data['customer']['id']);
        $ticket = $state['details'][$ticketId] ?? $data['ticket_details'][$ticketId] ?? null;

        if (! is_array($ticket)) {
            return [
                'result' => 'error',
                'message' => 'Ticket Not Found',
            ];
        }

        return ['result' => 'success', ...$ticket];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function openTicketResponse(array $data, array $parameters): array
    {
        $clientId = (int) ($parameters['clientid'] ?? 0);
        $departmentId = (int) ($parameters['deptid'] ?? 0);

        if ($clientId !== (int) $data['customer']['id'] || ! in_array($departmentId, [1, 2], true)) {
            return ['result' => 'error', 'message' => 'Invalid customer or support department'];
        }

        $state = $this->ticketState($data, $clientId);
        $ticketId = max(array_merge(
            array_map(static fn (array $ticket): int => (int) ($ticket['id'] ?? 0), $data['tickets']),
            array_map('intval', array_keys($state['details'])),
            [6000],
        )) + 1;
        $ticketNumber = 'DEMO-'.$ticketId;
        $date = now()->format('Y-m-d H:i:s');
        $departmentName = $departmentId === 1 ? 'General Support' : 'Billing Support';
        $reply = [
            'replyid' => 0,
            'userid' => $clientId,
            'requestor_name' => $data['customer']['fullname'],
            'requestor_type' => 'Owner',
            'date' => $date,
            'message' => (string) ($parameters['message'] ?? ''),
            'admin' => '',
            'attachments' => $this->attachmentMetadata($parameters['attachments'] ?? null),
        ];
        $detail = [
            'ticketid' => $ticketId,
            'tid' => $ticketNumber,
            'userid' => $clientId,
            'deptid' => $departmentId,
            'deptname' => $departmentName,
            'subject' => (string) ($parameters['subject'] ?? ''),
            'status' => 'Open',
            'priority' => (string) ($parameters['priority'] ?? 'Medium'),
            'date' => $date,
            'lastreply' => $date,
            'replies' => ['reply' => [$reply]],
            'notes' => ['note' => []],
        ];
        $state['tickets'][] = [
            'id' => $ticketId,
            'tid' => $ticketNumber,
            'deptid' => $departmentId,
            'deptname' => $departmentName,
            'userid' => $clientId,
            'date' => $date,
            'subject' => $detail['subject'],
            'status' => 'Open',
            'priority' => $detail['priority'],
            'lastreply' => $date,
        ];
        $state['details'][$ticketId] = $detail;
        $state['attachment_data'][$ticketId][0] = $this->decodeAttachmentInput($parameters['attachments'] ?? null);
        $this->saveTicketState($data, $clientId, $state);

        return ['result' => 'success', 'id' => $ticketId, 'tid' => $ticketNumber, 'c' => 'demo-ticket-access'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function addTicketReplyResponse(array $data, array $parameters): array
    {
        $clientId = (int) ($parameters['clientid'] ?? 0);
        $ticketId = (int) ($parameters['ticketid'] ?? 0);

        if ($clientId !== (int) $data['customer']['id']) {
            return ['result' => 'error', 'message' => 'Client ID not found'];
        }

        $state = $this->ticketState($data, $clientId);
        $ticket = $state['details'][$ticketId] ?? $data['ticket_details'][$ticketId] ?? null;

        if (! is_array($ticket) || (int) ($ticket['userid'] ?? 0) !== $clientId || strcasecmp((string) ($ticket['status'] ?? ''), 'Closed') === 0) {
            return ['result' => 'error', 'message' => 'Ticket ID not found or closed'];
        }

        $replies = $ticket['replies']['reply'] ?? [];

        if (! is_array($replies)) {
            $replies = [];
        }

        $replyIds = array_map(static fn (array $reply): int => (int) ($reply['replyid'] ?? -1), $replies);
        $replyId = max($replyIds ?: [-1]) + 1;
        $date = now()->format('Y-m-d H:i:s');
        $replies[] = [
            'replyid' => $replyId,
            'userid' => $clientId,
            'requestor_name' => $data['customer']['fullname'],
            'requestor_type' => 'Owner',
            'date' => $date,
            'message' => (string) ($parameters['message'] ?? ''),
            'admin' => '',
            'attachments' => $this->attachmentMetadata($parameters['attachments'] ?? null),
        ];
        $ticket['replies'] = ['reply' => $replies];
        $ticket['status'] = 'Customer-Reply';
        $ticket['lastreply'] = $date;
        $state['details'][$ticketId] = $ticket;
        $state['attachment_data'][$ticketId][$replyId] = $this->decodeAttachmentInput($parameters['attachments'] ?? null);

        foreach ($state['tickets'] as &$summary) {
            if ((int) ($summary['id'] ?? 0) === $ticketId) {
                $summary['status'] = 'Customer-Reply';
                $summary['lastreply'] = $date;
            }
        }
        unset($summary);

        if (! array_filter($state['tickets'], static fn (array $summary): bool => (int) ($summary['id'] ?? 0) === $ticketId)) {
            $state['tickets'][] = [
                'id' => $ticketId,
                'tid' => (string) ($ticket['tid'] ?? $ticketId),
                'deptid' => $ticket['deptid'] ?? null,
                'deptname' => $ticket['deptname'] ?? '',
                'userid' => $clientId,
                'date' => $ticket['date'] ?? $date,
                'subject' => $ticket['subject'] ?? 'Support ticket',
                'status' => 'Customer-Reply',
                'priority' => $ticket['priority'] ?? '',
                'lastreply' => $date,
            ];
        }

        $this->saveTicketState($data, $clientId, $state);

        return ['result' => 'success'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    private function ticketAttachmentResponse(array $data, array $parameters): array
    {
        $state = $this->ticketState($data, (int) $data['customer']['id']);
        $replyId = (int) ($parameters['relatedid'] ?? -1);
        $index = (int) ($parameters['index'] ?? -1);
        $type = (string) ($parameters['type'] ?? '');

        if ($type !== 'reply' || $replyId < 0 || $index < 0) {
            return ['result' => 'error', 'message' => 'Attachment not found'];
        }

        $contents = null;
        $file = null;

        foreach ($state['details'] as $ticketId => $detail) {
            $replyList = $detail['replies']['reply'] ?? [];

            foreach (is_array($replyList) ? $replyList : [] as $candidate) {
                if ((int) ($candidate['replyid'] ?? -1) !== $replyId) {
                    continue;
                }

                $metadata = $candidate['attachments'] ?? [];
                $file = is_array($metadata) ? ($metadata[$index] ?? null) : null;
                $contents = $state['attachment_data'][$ticketId][$replyId][$index] ?? null;
                break 2;
            }
        }

        if (! is_array($file) || ! is_string($contents)) {
            return ['result' => 'error', 'message' => 'Attachment not found'];
        }

        return [
            'result' => 'success',
            'filename' => (string) ($file['filename'] ?? 'attachment'),
            'data' => base64_encode($contents),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{tickets: array<int, array<string, mixed>>, details: array<int, array<string, mixed>>, attachment_data: array<int, array<int, array<int, string>>>}
     */
    private function ticketState(array $data, int $clientId): array
    {
        $empty = ['tickets' => [], 'details' => [], 'attachment_data' => []];

        if ($clientId !== (int) $data['customer']['id']) {
            return $empty;
        }

        $state = Cache::get($this->ticketStateKey($clientId), $empty);

        return is_array($state) ? array_merge($empty, $state) : $empty;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{tickets: array<int, array<string, mixed>>, details: array<int, array<string, mixed>>, attachment_data: array<int, array<int, array<int, string>>>}  $state
     */
    private function saveTicketState(array $data, int $clientId, array $state): void
    {
        if ($clientId === (int) $data['customer']['id']) {
            Cache::put($this->ticketStateKey($clientId), $state, now()->addDay());
        }
    }

    private function ticketStateKey(int $clientId): string
    {
        return sprintf('whmcs:fake:tickets:%s:client:%d', $this->scenario(), $clientId);
    }

    /**
     * @return array<int, array{filename: string, index: int}>
     */
    private function attachmentMetadata(mixed $encodedAttachments): array
    {
        if (! is_string($encodedAttachments) || $encodedAttachments === '') {
            return [];
        }

        $json = base64_decode($encodedAttachments, true);
        $files = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($files)) {
            return [];
        }

        $metadata = [];

        foreach (array_values($files) as $index => $file) {
            if (is_array($file) && is_string($file['name'] ?? null) && is_string($file['data'] ?? null)) {
                $metadata[] = ['filename' => basename($file['name']), 'index' => $index];
            }
        }

        return $metadata;
    }

    /**
     * @return array<int, string>
     */
    private function decodeAttachmentInput(mixed $encodedAttachments): array
    {
        if (! is_string($encodedAttachments) || $encodedAttachments === '') {
            return [];
        }

        $json = base64_decode($encodedAttachments, true);
        $files = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($files)) {
            return [];
        }

        $contents = [];

        foreach (array_values($files) as $file) {
            $decoded = is_array($file) && is_string($file['data'] ?? null)
                ? base64_decode($file['data'], true)
                : false;

            $contents[] = is_string($decoded) ? $decoded : '';
        }

        return $contents;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function response(array $data): Response
    {
        return new Response(Factory::psr7Response($data));
    }

    private function scenario(): string
    {
        $scenario = strtolower(trim((string) config('whmcs.demo_scenario', 'active')));
        $scenario = $scenario === '' ? 'active' : $scenario;

        if (! in_array($scenario, self::SCENARIOS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported WHMCS demo scenario [%s]. Available scenarios: %s.',
                $scenario,
                implode(', ', self::SCENARIOS),
            ));
        }

        return $scenario;
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $scenario): array
    {
        if (isset($this->fixtures[$scenario])) {
            return $this->fixtures[$scenario];
        }

        $path = __DIR__.'/Demo/fixtures/'.$scenario.'.php';

        if (! is_file($path)) {
            throw new InvalidArgumentException(sprintf('Missing WHMCS demo fixture [%s].', $scenario));
        }

        $fixture = require $path;

        if (! is_array($fixture)) {
            throw new InvalidArgumentException(sprintf('Invalid WHMCS demo fixture [%s].', $scenario));
        }

        return $this->fixtures[$scenario] = $fixture;
    }
}
