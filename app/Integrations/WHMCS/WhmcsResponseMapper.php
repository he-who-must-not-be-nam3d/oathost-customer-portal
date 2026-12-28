<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\Announcement;
use App\Integrations\WHMCS\DTOs\CustomerContact;
use App\Integrations\WHMCS\DTOs\CustomerSummary;
use App\Integrations\WHMCS\DTOs\Domain;
use App\Integrations\WHMCS\DTOs\HostingService;
use App\Integrations\WHMCS\DTOs\Invoice;
use App\Integrations\WHMCS\DTOs\InvoiceDetails;
use App\Integrations\WHMCS\DTOs\InvoiceLineItem;
use App\Integrations\WHMCS\DTOs\Payment;
use App\Integrations\WHMCS\DTOs\PaymentMethod;
use App\Integrations\WHMCS\DTOs\ProductPrice;
use App\Integrations\WHMCS\DTOs\StoreProduct;
use App\Integrations\WHMCS\DTOs\SupportDepartment;
use App\Integrations\WHMCS\DTOs\SupportTicket;
use App\Integrations\WHMCS\DTOs\SupportTicketAttachment;
use App\Integrations\WHMCS\DTOs\SupportTicketDetails;
use App\Integrations\WHMCS\DTOs\SupportTicketReply;
use App\Integrations\WHMCS\DTOs\TldPricing;
use App\Integrations\WHMCS\DTOs\WhmcsClientPage;
use App\Integrations\WHMCS\DTOs\WhmcsClientRecord;
use App\Integrations\WHMCS\DTOs\WhmcsOrder;
use Carbon\CarbonImmutable;
use Throwable;

class WhmcsResponseMapper
{
    private const PRODUCT_CYCLES = [
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'semiannually' => 'Semi-annually',
        'annually' => 'Annually',
        'biennially' => 'Biennially',
        'triennially' => 'Triennially',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function customer(array $data): CustomerSummary
    {
        $client = $data['client'] ?? null;

        if (! is_array($client)) {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'client');
        }

        $id = $this->integer($client['id'] ?? $client['client_id'] ?? $client['userid'] ?? null);

        if ($id === null || $id <= 0) {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'client ID');
        }

        $name = $this->text($client['fullname'] ?? null);

        if ($name === '') {
            $name = trim($this->text($client['firstname'] ?? null).' '.$this->text($client['lastname'] ?? null));
        }

        return new CustomerSummary(
            id: $id,
            name: $name !== '' ? $name : $this->text($client['email'] ?? null),
            email: $this->text($client['email'] ?? null),
            status: $this->text($client['status'] ?? null) ?: 'Unknown',
            currencyCode: $this->text($client['currency_code'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function whmcsClientPage(array $data): WhmcsClientPage
    {
        $records = $this->records($data, 'clients', 'client', 'GetClients');
        $totalResults = $this->integer($data['totalresults'] ?? count($records));

        if ($totalResults === null || $totalResults < count($records)) {
            throw WhmcsApiException::invalidResponse('GetClients', 'total results');
        }

        $clients = [];

        foreach ($records as $record) {
            $id = $this->integer($record['id'] ?? $record['client_id'] ?? $record['clientid'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetClients', 'client ID');
            }

            $country = strtoupper($this->text($record['country'] ?? null));

            $clients[] = new WhmcsClientRecord(
                id: $id,
                firstName: $this->text($record['firstname'] ?? null),
                lastName: $this->text($record['lastname'] ?? null),
                companyName: $this->nullableText($record['companyname'] ?? null),
                email: $this->text($record['email'] ?? null),
                status: $this->text($record['status'] ?? null),
                address1: $this->nullableText($record['address1'] ?? null),
                address2: $this->nullableText($record['address2'] ?? null),
                city: $this->nullableText($record['city'] ?? null),
                state: $this->nullableText($record['state'] ?? null),
                postcode: $this->nullableText($record['postcode'] ?? null),
                country: strlen($country) === 2 ? $country : null,
                phoneNumber: $this->nullableText($record['phonenumber'] ?? null),
            );
        }

        return new WhmcsClientPage($clients, $totalResults);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function customerContact(array $data): CustomerContact
    {
        $client = $data['client'] ?? null;

        if (! is_array($client)) {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'client');
        }

        $id = $this->integer($client['id'] ?? $client['client_id'] ?? $client['userid'] ?? null);
        $email = $this->text($client['email'] ?? null);

        if ($id === null || $id <= 0 || $email === '') {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'customer contact');
        }

        return new CustomerContact(
            clientId: $id,
            email: $email,
            localAttributes: [
                'firstname' => $this->text($client['firstname'] ?? null),
                'lastname' => $this->text($client['lastname'] ?? null),
                'companyname' => $this->nullableText($client['companyname'] ?? null),
                'address1' => $this->text($client['address1'] ?? null),
                'address2' => $this->nullableText($client['address2'] ?? null),
                'city' => $this->text($client['city'] ?? null),
                'state' => $this->text($client['state'] ?? null),
                'postcode' => $this->text($client['postcode'] ?? null),
                'country' => strtoupper($this->text($client['country'] ?? null)),
                'phonenumber' => $this->text($client['phonenumber'] ?? null),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, HostingService>
     */
    public function hostingServices(array $data): array
    {
        $services = [];

        foreach ($this->records($data, 'products', 'product', 'GetClientsProducts') as $item) {
            $id = $this->integer($item['id'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetClientsProducts', 'product ID');
            }

            $services[] = new HostingService(
                id: $id,
                productName: $this->text($item['translated_name'] ?? $item['name'] ?? null) ?: 'Hosting service',
                domain: $this->nullableText($item['domain'] ?? null),
                status: $this->text($item['status'] ?? null) ?: 'Unknown',
                billingCycle: $this->text($item['billingcycle'] ?? null),
                nextDueDate: $this->date($item['nextduedate'] ?? null),
                recurringAmount: $this->money($item['recurringamount'] ?? null),
                registrationDate: $this->date($item['regdate'] ?? $item['registrationdate'] ?? null),
                groupName: $this->nullableText($item['groupname'] ?? null),
            );
        }

        return $services;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, Domain>
     */
    public function domains(array $data): array
    {
        $domains = [];

        foreach ($this->records($data, 'domains', 'domain', 'GetClientsDomains') as $item) {
            $id = $this->integer($item['id'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetClientsDomains', 'domain ID');
            }

            $domains[] = new Domain(
                id: $id,
                domainName: $this->text($item['domainname'] ?? null),
                status: $this->text($item['status'] ?? null) ?: 'Unknown',
                registrar: $this->text($item['registrar'] ?? null),
                expiryDate: $this->date($item['expirydate'] ?? null),
                nextDueDate: $this->date($item['nextduedate'] ?? null),
                recurringAmount: $this->money($item['recurringamount'] ?? null),
                registrationDate: $this->date($item['registrationdate'] ?? $item['regdate'] ?? null),
                nameservers: $this->nameservers($item),
                autoRenew: $this->autoRenew($item['donotrenew'] ?? null),
            );
        }

        return $domains;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, Invoice>
     */
    public function invoices(array $data): array
    {
        $invoices = [];

        foreach ($this->records($data, 'invoices', 'invoice', 'GetInvoices') as $item) {
            $id = $this->integer($item['id'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetInvoices', 'invoice ID');
            }

            $invoices[] = new Invoice(
                id: $id,
                number: $this->text($item['invoicenum'] ?? null),
                date: $this->date($item['date'] ?? null),
                dueDate: $this->date($item['duedate'] ?? null),
                total: $this->money($item['total'] ?? null),
                status: $this->text($item['status'] ?? null) ?: 'Unknown',
                currencyCode: $this->text($item['currencycode'] ?? null),
            );
        }

        return $invoices;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, StoreProduct>
     */
    public function products(array $data): array
    {
        $products = [];

        foreach ($this->records($data, 'products', 'product', 'GetProducts') as $item) {
            $id = $this->integer($item['pid'] ?? null);
            $groupId = $this->integer($item['gid'] ?? null);

            if ($id === null || $id <= 0 || $groupId === null || $groupId <= 0) {
                throw WhmcsApiException::invalidResponse('GetProducts', 'product and group IDs');
            }

            $name = $this->text($item['name'] ?? null);

            if ($name === '') {
                throw WhmcsApiException::invalidResponse('GetProducts', 'product name');
            }

            $products[] = new StoreProduct(
                id: $id,
                groupId: $groupId,
                type: $this->text($item['type'] ?? null) ?: 'other',
                name: $name,
                description: $this->plainText($item['description'] ?? null),
                payType: strtolower($this->text($item['paytype'] ?? null) ?: 'recurring'),
                pricing: $this->productPricing($item['pricing'] ?? null, $this->text($item['paytype'] ?? null)),
                configOptions: $this->productOptions($item['configoptions'] ?? null),
                customFields: $this->productCustomFields($item['customfields'] ?? null),
            );
        }

        return $products;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, TldPricing>
     */
    public function tldPricing(array $data): array
    {
        $pricing = $data['pricing'] ?? null;

        if ($pricing === null || $pricing === []) {
            return [];
        }

        if (! is_array($pricing)) {
            throw WhmcsApiException::invalidResponse('GetTLDPricing', 'pricing');
        }

        $tlds = [];

        foreach ($pricing as $key => $item) {
            if (! is_array($item)) {
                throw WhmcsApiException::invalidResponse('GetTLDPricing', 'pricing entry');
            }

            $tld = strtolower(ltrim($this->text($item['tld'] ?? $key), '.'));

            if ($tld === '' || ! preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/', $tld)) {
                continue;
            }

            $registration = $this->termPricing($item['register'] ?? null, 'GetTLDPricing');
            $transfer = $this->termPricing($item['transfer'] ?? null, 'GetTLDPricing');

            if ($registration !== [] || $transfer !== []) {
                $tlds[] = new TldPricing('.'.$tld, $registration, $transfer);
            }
        }

        usort($tlds, static fn (TldPricing $left, TldPricing $right): int => strcmp($left->tld, $right->tld));

        return $tlds;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function tldCurrencyCode(array $data): string
    {
        $currency = $data['currency'] ?? null;
        $code = is_array($currency) ? strtoupper($this->text($currency['code'] ?? null)) : '';

        if (! preg_match('/^[A-Z]{3}$/', $code)) {
            throw WhmcsApiException::invalidResponse('GetTLDPricing', 'currency code');
        }

        return $code;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function invoiceDetails(array $data): InvoiceDetails
    {
        $invoiceId = $this->integer($data['invoiceid'] ?? null);
        $clientId = $this->integer($data['userid'] ?? null);

        if ($invoiceId === null || $invoiceId <= 0 || $clientId === null || $clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetInvoice', 'invoice and customer IDs');
        }

        $invoice = new Invoice(
            id: $invoiceId,
            number: $this->text($data['invoicenum'] ?? null) ?: (string) $invoiceId,
            date: $this->date($data['date'] ?? null),
            dueDate: $this->date($data['duedate'] ?? null),
            total: $this->strictMoney($data['total'] ?? null, 'GetInvoice', 'total'),
            status: $this->text($data['status'] ?? null) ?: 'Unknown',
            currencyCode: $this->text($data['currencycode'] ?? null),
        );

        $balance = isset($data['balance'])
            ? $this->strictMoney($data['balance'], 'GetInvoice', 'balance')
            : null;
        $rawItems = $data['items'] ?? null;
        $items = $rawItems === null || $rawItems === '' || $rawItems === []
            ? []
            : $this->records($data, 'items', 'item', 'GetInvoice');
        $lineItems = [];

        foreach ($items as $item) {
            $lineItems[] = new InvoiceLineItem(
                type: $this->text($item['type'] ?? null),
                description: $this->text($item['description'] ?? null),
                amount: $this->strictMoney($item['amount'] ?? null, 'GetInvoice', 'item amount'),
                taxed: filter_var($item['taxed'] ?? false, FILTER_VALIDATE_BOOLEAN),
            );
        }

        return new InvoiceDetails(
            invoice: $invoice,
            balance: $balance,
            items: $lineItems,
            subtotal: $this->nullableMoney($data['subtotal'] ?? null, 'GetInvoice', 'subtotal'),
            credit: $this->nullableMoney($data['credit'] ?? null, 'GetInvoice', 'credit'),
            tax: $this->nullableMoney($data['tax'] ?? null, 'GetInvoice', 'tax'),
            tax2: $this->nullableMoney($data['tax2'] ?? null, 'GetInvoice', 'tax2'),
            taxRate: $this->nullableMoney($data['taxrate'] ?? null, 'GetInvoice', 'tax rate'),
            taxRate2: $this->nullableMoney($data['taxrate2'] ?? null, 'GetInvoice', 'secondary tax rate'),
            datePaid: $this->date($data['datepaid'] ?? null),
            paymentMethod: $this->nullableText($data['paymentmethod'] ?? null),
            notes: $this->plainText($data['notes'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, Payment>
     */
    public function payments(array $data): array
    {
        $payments = [];

        foreach ($this->records($data, 'transactions', 'transaction', 'GetTransactions') as $item) {
            $id = $this->integer($item['id'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetTransactions', 'transaction ID');
            }

            $payments[] = new Payment(
                id: $id,
                invoiceId: $this->nullableInteger($item['invoiceid'] ?? null),
                gateway: $this->text($item['gateway'] ?? null),
                description: $this->text($item['description'] ?? null),
                amount: $this->money($item['amountin'] ?? null),
                date: $this->date($item['date'] ?? null),
                amountOut: $this->money($item['amountout'] ?? null),
                fees: $this->money($item['fees'] ?? null),
            );
        }

        return $payments;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, PaymentMethod>
     */
    public function paymentMethods(array $data): array
    {
        $methods = [];

        foreach ($this->records($data, 'paymentmethods', 'paymentmethod', 'GetPaymentMethods') as $item) {
            $module = $this->text($item['module'] ?? null);
            $displayName = $this->text($item['displayname'] ?? null);

            if ($module === '' || $displayName === '') {
                throw WhmcsApiException::invalidResponse('GetPaymentMethods', 'payment method');
            }

            $methods[] = new PaymentMethod($module, $displayName);
        }

        return $methods;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, WhmcsOrder>
     */
    public function orders(array $data): array
    {
        $orders = [];

        foreach ($this->records($data, 'orders', 'order', 'GetOrders') as $item) {
            $id = $this->integer($item['id'] ?? null);
            $clientId = $this->integer($item['userid'] ?? null);

            if ($id === null || $id <= 0 || $clientId === null || $clientId <= 0) {
                throw WhmcsApiException::invalidResponse('GetOrders', 'order and customer IDs');
            }

            $orders[] = new WhmcsOrder(
                id: $id,
                clientId: $clientId,
                status: $this->text($item['status'] ?? null) ?: 'Unknown',
                invoiceId: $this->nullableInteger($item['invoiceid'] ?? null),
                date: $this->date($item['date'] ?? null),
            );
        }

        return $orders;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, SupportTicket>
     */
    public function tickets(array $data): array
    {
        $tickets = [];

        foreach ($this->records($data, 'tickets', 'ticket', 'GetTickets') as $item) {
            $id = $this->integer($item['id'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetTickets', 'ticket ID');
            }

            $tickets[] = new SupportTicket(
                id: $id,
                ticketNumber: $this->text($item['tid'] ?? null) ?: (string) $id,
                subject: $this->text($item['subject'] ?? null) ?: 'Support ticket',
                status: $this->text($item['status'] ?? null) ?: 'Unknown',
                priority: $this->text($item['priority'] ?? null),
                departmentId: $this->nullableInteger($item['deptid'] ?? null),
                lastReplyAt: $this->date($item['lastreply'] ?? $item['date'] ?? null),
                departmentName: $this->text($item['deptname'] ?? null),
                createdAt: $this->date($item['date'] ?? null),
            );
        }

        return $tickets;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function ticketDetails(array $data): SupportTicketDetails
    {
        $id = $this->integer($data['ticketid'] ?? null);
        $clientId = $this->integer($data['userid'] ?? null);

        if ($id === null || $id <= 0 || $clientId === null || $clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTicket', 'ticket and customer IDs');
        }

        $ticket = new SupportTicket(
            id: $id,
            ticketNumber: $this->text($data['tid'] ?? null) ?: (string) $id,
            subject: $this->text($data['subject'] ?? null) ?: 'Support ticket',
            status: $this->text($data['status'] ?? null) ?: 'Unknown',
            priority: $this->text($data['priority'] ?? null),
            departmentId: $this->nullableInteger($data['deptid'] ?? null),
            lastReplyAt: $this->date($data['lastreply'] ?? null),
            departmentName: $this->text($data['deptname'] ?? null),
            createdAt: $this->date($data['date'] ?? null),
        );

        $replies = [];

        foreach ($this->records($data, 'replies', 'reply', 'GetTicket') as $reply) {
            $replyId = $this->integer($reply['replyid'] ?? null);

            if ($replyId === null || $replyId < 0) {
                throw WhmcsApiException::invalidResponse('GetTicket', 'reply ID');
            }

            $admin = $this->text($reply['admin'] ?? null);
            $requestorType = strtolower($this->text($reply['requestor_type'] ?? null));
            $isStaff = $admin !== '' || in_array($requestorType, ['operator', 'admin'], true);
            $author = $this->text($reply['requestor_name'] ?? $reply['name'] ?? null);

            if ($author === '' && $isStaff) {
                $author = $admin !== '' ? $admin : 'Support team';
            } elseif ($author === '') {
                $author = 'Customer';
            }

            $replies[] = new SupportTicketReply(
                id: $replyId,
                author: $author,
                isStaff: $isStaff,
                createdAt: $this->date($reply['date'] ?? null),
                message: is_scalar($reply['message'] ?? null) ? (string) $reply['message'] : '',
                attachments: $this->ticketAttachments($reply['attachments'] ?? null, $replyId),
            );
        }

        return new SupportTicketDetails($ticket, $clientId, $replies);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, SupportDepartment>
     */
    public function supportDepartments(array $data): array
    {
        $departments = [];

        foreach ($this->records($data, 'departments', 'department', 'GetSupportDepartments') as $item) {
            $id = $this->integer($item['id'] ?? null);
            $name = $this->text($item['name'] ?? null);

            if ($id === null || $id <= 0 || $name === '') {
                continue;
            }

            $departments[] = new SupportDepartment($id, $name);
        }

        return $departments;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, Announcement>
     */
    public function announcements(array $data): array
    {
        $announcements = [];

        foreach ($this->records($data, 'announcements', 'announcement', 'GetAnnouncements') as $item) {
            if (array_key_exists('published', $item) && ! filter_var($item['published'], FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $id = $this->integer($item['id'] ?? null);

            if ($id === null || $id <= 0) {
                throw WhmcsApiException::invalidResponse('GetAnnouncements', 'announcement ID');
            }

            $announcements[] = new Announcement(
                id: $id,
                title: $this->text($item['title'] ?? null) ?: 'Announcement',
                body: $this->text($item['announcement'] ?? $item['body'] ?? null),
                publishedAt: $this->date($item['date'] ?? $item['published_at'] ?? null),
            );
        }

        return $announcements;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function records(array $data, string $key, string $singular, string $action): array
    {
        if (! array_key_exists($key, $data)
            || $data[$key] === null
            || $data[$key] === []
            || (is_string($data[$key]) && trim($data[$key]) === '')) {
            return [];
        }

        $value = $data[$key];

        if (! is_array($value)) {
            throw WhmcsApiException::invalidResponse($action, $key);
        }

        if (array_is_list($value)) {
            $records = $value;
        } elseif (array_key_exists($singular, $value)) {
            $nested = $value[$singular];

            if ($nested === null || $nested === [] || (is_string($nested) && trim($nested) === '')) {
                return [];
            }

            if (! is_array($nested)) {
                throw WhmcsApiException::invalidResponse($action, $key);
            }

            $records = array_is_list($nested) ? $nested : [$nested];
        } elseif (isset($value['id'])) {
            $records = [$value];
        } else {
            return [];
        }

        foreach ($records as $record) {
            if (! is_array($record)) {
                throw WhmcsApiException::invalidResponse($action, $key);
            }
        }

        /** @var array<int, array<string, mixed>> $records */
        return $records;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function nullableText(mixed $value): ?string
    {
        $text = $this->text($value);

        return $text === '' ? null : $text;
    }

    private function integer(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function nullableInteger(mixed $value): ?int
    {
        $integer = $this->integer($value);

        return $integer !== null && $integer > 0 ? $integer : null;
    }

    private function money(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        if (! is_string($value) || ! is_numeric(trim($value))) {
            return '0.00';
        }

        return trim($value);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<int, string>
     */
    private function nameservers(array $item): array
    {
        $nameservers = $item['nameservers'] ?? null;

        if (is_array($nameservers)) {
            return array_values(array_filter(array_map(
                fn (mixed $nameserver): string => $this->text($nameserver),
                $nameservers,
            ), fn (string $nameserver): bool => $nameserver !== ''));
        }

        $nameservers = [];

        for ($index = 1; $index <= 5; $index++) {
            $nameserver = $this->text($item['ns'.$index] ?? null);

            if ($nameserver !== '') {
                $nameservers[] = $nameserver;
            }
        }

        return $nameservers;
    }

    private function autoRenew(mixed $doNotRenew): ?bool
    {
        if (! is_scalar($doNotRenew)) {
            return null;
        }

        $disabled = filter_var($doNotRenew, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $disabled === null ? null : ! $disabled;
    }

    /**
     * @return array<string, array<string, ProductPrice>>
     */
    private function productPricing(mixed $pricing, string $payType): array
    {
        if (! is_array($pricing)) {
            throw WhmcsApiException::invalidResponse('GetProducts', 'pricing');
        }

        $mapped = [];

        if (strtolower($payType) === 'free') {
            foreach (array_keys($pricing) as $currency) {
                if (! is_string($currency)) {
                    continue;
                }

                $mapped[$currency] = [
                    'free' => new ProductPrice('free', 'Free', '0.00', '0.00', $currency, '', ''),
                ];
            }

            if ($mapped === []) {
                $mapped['*'] = ['free' => new ProductPrice('free', 'Free', '0.00', '0.00', '', '', '')];
            }

            return $mapped;
        }

        foreach ($pricing as $currency => $currencyPricing) {
            if (! is_string($currency) || ! is_array($currencyPricing)) {
                continue;
            }

            $cycles = [];
            $cycleMap = strtolower($payType) === 'onetime'
                ? ['onetime' => 'monthly']
                : array_combine(array_keys(self::PRODUCT_CYCLES), array_keys(self::PRODUCT_CYCLES));

            foreach ($cycleMap as $cycle => $priceKey) {
                $amount = $this->configuredPrice($currencyPricing[$priceKey] ?? null);

                if ($amount === null) {
                    continue;
                }

                $setupKey = match ($priceKey) {
                    'monthly' => 'msetupfee',
                    'quarterly' => 'qsetupfee',
                    'semiannually' => 'ssetupfee',
                    'annually' => 'asetupfee',
                    'biennially' => 'bsetupfee',
                    'triennially' => 'tsetupfee',
                    default => null,
                };
                $setupFee = $this->configuredPrice($setupKey !== null ? ($currencyPricing[$setupKey] ?? null) : null) ?? '0.00';
                $cycles[$cycle] = new ProductPrice(
                    billingCycle: $cycle,
                    cycleLabel: $cycle === 'onetime' ? 'One-time' : self::PRODUCT_CYCLES[$cycle],
                    amount: $amount,
                    setupFee: $setupFee,
                    currencyCode: $currency,
                    prefix: $this->text($currencyPricing['prefix'] ?? null),
                    suffix: $this->text($currencyPricing['suffix'] ?? null),
                );
            }

            $mapped[$currency] = $cycles;
        }

        return $mapped;
    }

    /**
     * @return array<int, array{id: int, name: string, type: string, required: bool, choices: array<int, array{id: int, name: string}>}>
     */
    private function productOptions(mixed $configOptions): array
    {
        if ($configOptions === null || $configOptions === []) {
            return [];
        }

        if (! is_array($configOptions)) {
            throw WhmcsApiException::invalidResponse('GetProducts', 'configurable options');
        }

        $mapped = [];

        foreach ($this->records(['configoptions' => $configOptions], 'configoptions', 'configoption', 'GetProducts') as $option) {
            $name = $this->text($option['name'] ?? null);

            if ($name === '') {
                continue;
            }

            $optionId = $this->nullableInteger($option['id'] ?? null);

            if ($optionId === null) {
                continue;
            }

            $choices = [];
            $rawChoices = $option['options'] ?? null;

            if (is_array($rawChoices)) {
                foreach ($this->records(['options' => $rawChoices], 'options', 'option', 'GetProducts') as $choice) {
                    $choiceName = $this->text($choice['name'] ?? null);
                    $choiceId = $this->nullableInteger($choice['id'] ?? null);

                    if ($choiceName !== '' && $choiceId !== null) {
                        $choices[] = ['id' => $choiceId, 'name' => $choiceName];
                    }
                }
            }

            $mapped[] = [
                'id' => $optionId,
                'name' => $name,
                'type' => strtolower($this->text($option['type'] ?? null)),
                'required' => filter_var($option['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'choices' => $choices,
            ];
        }

        return $mapped;
    }

    /**
     * @return array<int, array{id: int, name: string, description: string, required: bool}>
     */
    private function productCustomFields(mixed $customFields): array
    {
        if ($customFields === null || $customFields === []) {
            return [];
        }

        if (! is_array($customFields)) {
            throw WhmcsApiException::invalidResponse('GetProducts', 'custom fields');
        }

        $mapped = [];

        foreach ($this->records(['customfields' => $customFields], 'customfields', 'customfield', 'GetProducts') as $field) {
            $name = $this->text($field['name'] ?? null);

            if ($name === '') {
                continue;
            }

            $fieldId = $this->nullableInteger($field['id'] ?? null);

            if ($fieldId === null) {
                continue;
            }

            $mapped[] = [
                'id' => $fieldId,
                'name' => $name,
                'description' => $this->plainText($field['description'] ?? null),
                'required' => filter_var($field['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $mapped;
    }

    /**
     * @return array<int, string>
     */
    private function termPricing(mixed $pricing, string $action): array
    {
        if ($pricing === null || $pricing === []) {
            return [];
        }

        if (! is_array($pricing)) {
            throw WhmcsApiException::invalidResponse($action, 'term pricing');
        }

        $mapped = [];

        foreach ($pricing as $term => $amount) {
            if (! is_numeric($term) || (int) $term <= 0) {
                continue;
            }

            $price = $this->configuredPrice($amount);

            if ($price !== null) {
                $mapped[(int) $term] = $price;
            }
        }

        ksort($mapped);

        return $mapped;
    }

    private function configuredPrice(mixed $value): ?string
    {
        if (! is_scalar($value) || ! is_numeric(trim((string) $value))) {
            return null;
        }

        $price = (float) $value;

        if ($price < 0) {
            return null;
        }

        return number_format($price, 2, '.', '');
    }

    private function strictMoney(mixed $value, string $action, string $field): string
    {
        if (! is_scalar($value) || ! is_numeric(trim((string) $value))) {
            throw WhmcsApiException::invalidResponse($action, $field);
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function nullableMoney(mixed $value, string $action, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->strictMoney($value, $action, $field);
    }

    private function plainText(mixed $value): string
    {
        $text = strip_tags($this->text($value));

        return trim(preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /**
     * @return array<int, SupportTicketAttachment>
     */
    private function ticketAttachments(mixed $attachments, int $replyId): array
    {
        if (! is_array($attachments)) {
            return [];
        }

        $mapped = [];

        foreach ($attachments as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $filename = $this->text($attachment['filename'] ?? null);
            $index = $this->integer($attachment['index'] ?? null);

            if ($filename === '' || $index === null || $index < 0) {
                continue;
            }

            $mapped[] = new SupportTicketAttachment($filename, $replyId, $index);
        }

        return $mapped;
    }
}
