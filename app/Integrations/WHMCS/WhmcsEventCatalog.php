<?php

namespace App\Integrations\WHMCS;

class WhmcsEventCatalog
{
    private const RESOURCE_TYPES = [
        'client.updated' => 'client',
        'service.created' => 'service',
        'service.suspended' => 'service',
        'service.unsuspended' => 'service',
        'service.terminated' => 'service',
        'domain.transfer_completed' => 'domain',
        'domain.renewed' => 'domain',
        'invoice.created' => 'invoice',
        'invoice.paid' => 'invoice',
        'invoice.unpaid' => 'invoice',
        'invoice.cancelled' => 'invoice',
        'invoice.refunded' => 'invoice',
        'invoice.payment_applied' => 'invoice',
        'transaction.created' => 'transaction',
        'order.created' => 'order',
        'order.paid' => 'order',
        'ticket.opened' => 'ticket',
        'ticket.staff_replied' => 'ticket',
        'ticket.customer_replied' => 'ticket',
        'catalog.product_updated' => 'product',
        'catalog.tld_pricing_updated' => 'tld',
        'catalog.announcement_updated' => 'announcement',
    ];

    public static function resourceType(string $event): ?string
    {
        return self::RESOURCE_TYPES[$event] ?? null;
    }

    public static function isGlobal(string $event): bool
    {
        return in_array($event, [
            'catalog.product_updated',
            'catalog.tld_pricing_updated',
            'catalog.announcement_updated',
        ], true);
    }

    /**
     * @return array{category: string, event: string, title: string, message: string}|null
     */
    public static function notification(string $event): ?array
    {
        return match ($event) {
            'service.created' => [
                'category' => 'hosting',
                'event' => 'service_created',
                'title' => 'Hosting service added',
                'message' => 'A hosting service was added to your WHMCS account.',
            ],
            'service.suspended' => [
                'category' => 'hosting',
                'event' => 'service_suspended',
                'title' => 'Hosting service suspended',
                'message' => 'A hosting service status changed in WHMCS. Review your services for details.',
            ],
            'service.unsuspended' => [
                'category' => 'hosting',
                'event' => 'service_unsuspended',
                'title' => 'Hosting service reactivated',
                'message' => 'A hosting service status changed in WHMCS. Review your services for details.',
            ],
            'service.terminated' => [
                'category' => 'hosting',
                'event' => 'service_terminated',
                'title' => 'Hosting service updated',
                'message' => 'A hosting service status changed in WHMCS. Review your services for details.',
            ],
            'domain.transfer_completed' => [
                'category' => 'domains',
                'event' => 'domain_transfer_completed',
                'title' => 'Domain transfer completed',
                'message' => 'A domain transfer was completed in WHMCS.',
            ],
            'domain.renewed' => [
                'category' => 'domains',
                'event' => 'domain_renewed',
                'title' => 'Domain renewal completed',
                'message' => 'A domain renewal was completed in WHMCS.',
            ],
            'invoice.created' => [
                'category' => 'billing',
                'event' => 'invoice_created',
                'title' => 'New invoice available',
                'message' => 'A new invoice is available in your WHMCS billing account.',
            ],
            'invoice.paid' => [
                'category' => 'payments',
                'event' => 'invoice_paid',
                'title' => 'Invoice payment confirmed',
                'message' => 'WHMCS confirmed an invoice payment.',
            ],
            'invoice.unpaid' => [
                'category' => 'billing',
                'event' => 'invoice_unpaid',
                'title' => 'Invoice status updated',
                'message' => 'An invoice status changed in WHMCS. Review your billing account for details.',
            ],
            'invoice.cancelled' => [
                'category' => 'billing',
                'event' => 'invoice_cancelled',
                'title' => 'Invoice cancelled',
                'message' => 'An invoice status changed in WHMCS. Review your billing account for details.',
            ],
            'invoice.refunded' => [
                'category' => 'payments',
                'event' => 'invoice_refunded',
                'title' => 'Invoice refund recorded',
                'message' => 'WHMCS recorded a refund against an invoice.',
            ],
            'invoice.payment_applied', 'transaction.created' => [
                'category' => 'payments',
                'event' => 'payment_recorded',
                'title' => 'Payment activity recorded',
                'message' => 'Payment activity was recorded in WHMCS.',
            ],
            'ticket.opened' => [
                'category' => 'support',
                'event' => 'ticket_opened',
                'title' => 'Support ticket opened',
                'message' => 'A support ticket was opened in WHMCS.',
            ],
            'ticket.staff_replied' => [
                'category' => 'support',
                'event' => 'ticket_staff_replied',
                'title' => 'Support replied to your ticket',
                'message' => 'A new support reply is available in your WHMCS ticket.',
            ],
            'catalog.announcement_updated' => [
                'category' => 'announcements',
                'event' => 'whmcs_announcement',
                'title' => 'Service announcement',
                'message' => 'A service announcement is available.',
            ],
            default => null,
        };
    }
}
