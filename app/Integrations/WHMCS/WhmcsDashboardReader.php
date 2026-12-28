<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\Announcement;
use App\Integrations\WHMCS\DTOs\CustomerContact;
use App\Integrations\WHMCS\DTOs\CustomerSummary;
use App\Integrations\WHMCS\DTOs\Domain;
use App\Integrations\WHMCS\DTOs\HostingService;
use App\Integrations\WHMCS\DTOs\Invoice;
use App\Integrations\WHMCS\DTOs\Payment;
use App\Integrations\WHMCS\DTOs\SupportTicket;

class WhmcsDashboardReader
{
    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    public function customerSummary(int $clientId): CustomerSummary
    {
        $data = $this->api->callOrFail('GetClientsDetails', [
            'clientid' => $clientId,
        ]);

        $customer = $this->mapper->customer($data);

        if ($customer->id !== $clientId) {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'customer match');
        }

        return $customer;
    }

    public function customerContact(int $clientId): CustomerContact
    {
        if ($clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'customer ID');
        }

        $contact = $this->mapper->customerContact($this->api->callOrFail('GetClientsDetails', [
            'clientid' => $clientId,
        ]));

        if ($contact->clientId !== $clientId) {
            throw WhmcsApiException::invalidResponse('GetClientsDetails', 'customer match');
        }

        return $contact;
    }

    /**
     * @return array<int, HostingService>
     */
    public function hostingServices(int $clientId, int $limit = 25): array
    {
        return $this->mapper->hostingServices($this->api->callOrFail('GetClientsProducts', [
            'clientid' => $clientId,
            'limitnum' => $this->limit($limit),
        ]));
    }

    public function hostingService(int $clientId, int $serviceId): ?HostingService
    {
        if ($clientId <= 0 || $serviceId <= 0) {
            throw WhmcsApiException::invalidResponse('GetClientsProducts', 'customer and service IDs');
        }

        $data = $this->api->callOrFail('GetClientsProducts', [
            'clientid' => $clientId,
            'serviceid' => $serviceId,
            'limitnum' => 1,
        ]);

        $responseClientId = $data['clientid'] ?? null;

        if (is_numeric($responseClientId) && (int) $responseClientId !== $clientId) {
            throw WhmcsApiException::invalidResponse('GetClientsProducts', 'customer match');
        }

        foreach ($this->mapper->hostingServices($data) as $service) {
            if ($service->id === $serviceId) {
                return $service;
            }
        }

        return null;
    }

    /**
     * @return array<int, Domain>
     */
    public function domains(int $clientId, int $limit = 25): array
    {
        return $this->mapper->domains($this->api->callOrFail('GetClientsDomains', [
            'clientid' => $clientId,
            'limitnum' => $this->limit($limit),
        ]));
    }

    public function domain(int $clientId, int $domainId): ?Domain
    {
        if ($clientId <= 0 || $domainId <= 0) {
            throw WhmcsApiException::invalidResponse('GetClientsDomains', 'customer and domain IDs');
        }

        $data = $this->api->callOrFail('GetClientsDomains', [
            'clientid' => $clientId,
            'domainid' => $domainId,
            'limitnum' => 1,
        ]);

        $responseClientId = $data['clientid'] ?? null;

        if (is_numeric($responseClientId) && (int) $responseClientId !== $clientId) {
            throw WhmcsApiException::invalidResponse('GetClientsDomains', 'customer match');
        }

        foreach ($this->mapper->domains($data) as $domain) {
            if ($domain->id === $domainId) {
                return $domain;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $nameservers
     */
    public function updateNameservers(int $clientId, int $domainId, array $nameservers): void
    {
        if ($this->domain($clientId, $domainId) === null) {
            throw WhmcsApiException::invalidResponse('DomainUpdateNameservers', 'customer domain match');
        }

        $nameservers = array_values($nameservers);
        $parameters = ['domainid' => $domainId];

        foreach (array_slice($nameservers, 0, 5) as $index => $nameserver) {
            $parameters['ns'.($index + 1)] = $nameserver;
        }

        $this->api->callOrFail('DomainUpdateNameservers', $parameters);
    }

    public function updateAutoRenew(int $clientId, int $domainId, bool $autoRenew): void
    {
        if ($this->domain($clientId, $domainId) === null) {
            throw WhmcsApiException::invalidResponse('UpdateClientDomain', 'customer domain match');
        }

        $this->api->callOrFail('UpdateClientDomain', [
            'domainid' => $domainId,
            'donotrenew' => $autoRenew ? false : true,
        ]);
    }

    /**
     * @return array<int, Invoice>
     */
    public function invoices(int $clientId, int $limit = 10, ?string $status = null): array
    {
        $parameters = [
            'userid' => $clientId,
            'limitnum' => $this->limit($limit),
            'orderby' => 'duedate',
            'order' => 'desc',
        ];

        if ($status !== null && $status !== '') {
            $parameters['status'] = $status;
        }

        return $this->mapper->invoices($this->api->callOrFail('GetInvoices', $parameters));
    }

    /**
     * @return array<int, Payment>
     */
    public function recentPayments(int $clientId, int $limit = 5): array
    {
        $payments = array_values(array_filter(
            $this->mapper->payments($this->api->callOrFail('GetTransactions', [
                'clientid' => $clientId,
            ])),
            fn (Payment $payment): bool => (float) $payment->amount > 0,
        ));

        usort($payments, fn (Payment $left, Payment $right): int => ($right->date?->getTimestamp() ?? 0) <=> ($left->date?->getTimestamp() ?? 0));

        return array_slice($payments, 0, $this->limit($limit));
    }

    /**
     * @return array<int, SupportTicket>
     */
    public function openTickets(int $clientId, int $limit = 10): array
    {
        return $this->mapper->tickets($this->api->callOrFail('GetTickets', [
            'clientid' => $clientId,
            'status' => 'All Active Tickets',
            'limitnum' => $this->limit($limit),
        ]));
    }

    /**
     * @return array<int, Announcement>
     */
    public function announcements(int $limit = 5): array
    {
        $announcements = $this->mapper->announcements($this->api->callOrFail('GetAnnouncements', [
            'limitnum' => $this->limit($limit),
        ]));

        usort($announcements, fn (Announcement $left, Announcement $right): int => ($right->publishedAt?->getTimestamp() ?? 0) <=> ($left->publishedAt?->getTimestamp() ?? 0));

        return array_slice($announcements, 0, $this->limit($limit));
    }

    private function limit(int $limit): int
    {
        return max(1, min($limit, 100));
    }
}
