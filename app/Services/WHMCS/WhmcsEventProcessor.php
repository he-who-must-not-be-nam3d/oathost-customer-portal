<?php

namespace App\Services\WHMCS;

use App\Enums\ProvisioningStatus;
use App\Integrations\WHMCS\DTOs\CustomerContact;
use App\Integrations\WHMCS\DTOs\InvoiceDetails;
use App\Integrations\WHMCS\DTOs\Payment;
use App\Integrations\WHMCS\DTOs\SupportTicketDetails;
use App\Integrations\WHMCS\DTOs\WhmcsOrder;
use App\Integrations\WHMCS\WhmcsBillingReader;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsEventCatalog;
use App\Integrations\WHMCS\WhmcsOrderAcceptor;
use App\Integrations\WHMCS\WhmcsOrderReader;
use App\Integrations\WHMCS\WhmcsPaymentReader;
use App\Integrations\WHMCS\WhmcsStoreReader;
use App\Integrations\WHMCS\WhmcsSupportReader;
use App\Jobs\NotifyWhmcsAnnouncement;
use App\Jobs\RefreshDashboardSnapshot;
use App\Models\User;
use App\Models\WhmcsEvent;
use App\Services\Dashboard\AnnouncementSanitizer;
use App\Services\Dashboard\DashboardDataService;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhmcsEventProcessor
{
    public function __construct(
        private WhmcsDashboardReader $dashboardReader,
        private WhmcsBillingReader $billingReader,
        private WhmcsPaymentReader $paymentReader,
        private WhmcsSupportReader $supportReader,
        private WhmcsOrderReader $orderReader,
        private WhmcsStoreReader $storeReader,
        private WhmcsOrderAcceptor $orderAcceptor,
        private DashboardDataService $dashboard,
        private WhmcsSyncTracker $syncTracker,
        private PortalNotifier $notifier,
        private WhmcsContactSyncService $contactSync,
        private AnnouncementSanitizer $announcementSanitizer,
    ) {}

    public function process(string $eventId): void
    {
        $event = WhmcsEvent::query()->find($eventId);

        if ($event === null || in_array($event->status, ['processed', 'ignored'], true)) {
            return;
        }

        $event->forceFill([
            'status' => 'processing',
            'attempts' => $event->attempts + 1,
            'queued_at' => now(),
            'last_error' => null,
        ])->save();

        try {
            if (WhmcsEventCatalog::isGlobal($event->event)) {
                if (in_array($event->event, ['catalog.product_updated', 'catalog.tld_pricing_updated'], true)) {
                    $this->storeReader->forgetCatalog();
                    $this->finish($event, 'processed');

                    return;
                }

                $this->processAnnouncement($event);

                return;
            }

            if ($event->client_id === null || $event->client_id <= 0) {
                throw new \RuntimeException('Customer-scoped WHMCS events require a customer ID.');
            }

            $user = User::query()
                ->where('whmcs_customer_id', $event->client_id)
                ->first();

            if ($user === null || ! $user->isProvisioned()) {
                $this->finish($event, 'ignored', 'customer_not_linked');

                return;
            }

            $resource = $this->verifyResource($event);

            if ($event->event === 'client.updated' && $resource instanceof CustomerContact) {
                $this->contactSync->sync($user, $resource, $event->event_id);
            }

            if ($event->event === 'order.paid' && $resource instanceof WhmcsOrder && strcasecmp($resource->status, 'Pending') === 0) {
                $this->orderAcceptor->accept($resource->id);
            }

            $this->syncTracker->succeeded(
                $user,
                $event->client_id,
                $this->syncResource($event->resource_type),
            );

            $this->dashboard->forget($user);
            $this->syncTracker->queued($user, $event->client_id, 'dashboard');
            RefreshDashboardSnapshot::dispatch((int) $user->getKey(), $event->client_id);

            if ($resource !== null) {
                $this->sendEventNotification($user, $event, $resource);
            }

            $this->finish($event, 'processed');
        } catch (Throwable $exception) {
            $event->forceFill([
                'status' => 'pending',
                'queued_at' => now(),
                'last_error' => $exception::class,
            ])->save();

            if ($event->client_id !== null) {
                $user = User::query()->where('whmcs_customer_id', $event->client_id)->first();

                if ($user !== null && $user->isProvisioned()) {
                    $this->syncTracker->failed($user, $event->client_id, $this->syncResource($event->resource_type), $exception);
                }
            }

            Log::warning('WHMCS event processing failed and will be retried.', [
                'event_id' => $event->event_id,
                'event' => $event->event,
                'exception' => $exception::class,
            ]);

            throw $exception;
        }
    }

    private function verifyResource(WhmcsEvent $event): ?object
    {
        $customerId = (int) $event->client_id;
        $resourceId = (int) $event->resource_id;

        return match ($event->resource_type) {
            'client' => $this->dashboardReader->customerContact($customerId),
            'service' => $this->dashboardReader->hostingService($customerId, $resourceId),
            'domain' => $this->dashboardReader->domain($customerId, $resourceId),
            'invoice' => $this->billingReader->invoice($customerId, $resourceId),
            'transaction' => $this->transaction($customerId, $resourceId),
            'order' => $this->orderReader->order($customerId, $resourceId),
            'ticket' => $this->supportReader->ticket($customerId, $resourceId),
            default => null,
        };
    }

    private function transaction(int $clientId, int $transactionId): ?Payment
    {
        foreach ($this->paymentReader->transactions($clientId, 100) as $transaction) {
            if ($transaction->id === $transactionId) {
                return $transaction;
            }
        }

        return null;
    }

    private function sendEventNotification(User $user, WhmcsEvent $event, object $resource): void
    {
        $notification = WhmcsEventCatalog::notification($event->event);

        if ($notification === null) {
            return;
        }

        if ($event->event === 'transaction.created' && $resource instanceof Payment && $resource->invoiceId !== null) {
            $invoice = $this->billingReader->invoice((int) $event->client_id, $resource->invoiceId);

            if ($invoice !== null && in_array(strtolower($invoice->invoice->status), ['paid', 'refunded'], true)) {
                return;
            }
        }

        if ($resource instanceof InvoiceDetails) {
            if ($event->event === 'invoice.paid' && strcasecmp($resource->invoice->status, 'Paid') !== 0) {
                return;
            }

            if ($event->event === 'invoice.unpaid' && strcasecmp($resource->invoice->status, 'Unpaid') !== 0) {
                return;
            }
        }

        if ($resource instanceof SupportTicketDetails && $event->event === 'ticket.staff_replied') {
            $expectedReplyId = is_numeric($event->event_ref) ? (int) $event->event_ref : null;
            $reply = null;

            if ($expectedReplyId === null) {
                $replies = $resource->replies;
                $reply = $replies === [] ? null : $replies[array_key_last($replies)];
            } else {
                foreach ($resource->replies as $candidate) {
                    if ($candidate->id === $expectedReplyId) {
                        $reply = $candidate;
                        break;
                    }
                }
            }

            if ($reply === null || ! $reply->isStaff) {
                return;
            }
        }

        if ($event->event === 'ticket.customer_replied') {
            return;
        }

        $this->notifier->send(
            $user,
            $notification['category'].'.whmcs_'.$notification['event'].':'.$event->event_id,
            $notification['title'],
            $notification['message'],
        );
    }

    private function syncResource(string $resourceType): string
    {
        return match ($resourceType) {
            'client' => 'customer',
            'service' => 'services',
            'domain' => 'domains',
            'invoice' => 'invoices',
            'transaction' => 'transactions',
            'order' => 'orders',
            'ticket' => 'tickets',
            default => 'dashboard',
        };
    }

    private function finish(WhmcsEvent $event, string $status, ?string $reason = null): void
    {
        $event->forceFill([
            'status' => $status,
            'queued_at' => null,
            'processed_at' => now(),
            'last_error' => $reason,
        ])->save();
    }

    private function processAnnouncement(WhmcsEvent $event): void
    {
        $announcement = null;

        foreach ($this->dashboardReader->announcements(100) as $candidate) {
            if ($candidate->id === (int) $event->resource_id) {
                $announcement = $candidate;
                break;
            }
        }

        if ($announcement === null) {
            $this->finish($event, 'ignored', 'announcement_not_published_or_not_found');

            return;
        }

        $message = $this->announcementSanitizer->toPlainText($announcement->body);

        User::query()
            ->where('whmcs_provisioning_status', ProvisioningStatus::Provisioned->value)
            ->whereNotNull('whmcs_customer_id')
            ->where('whmcs_customer_id', '>', 0)
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($event, $announcement, $message): void {
                foreach ($users as $user) {
                    NotifyWhmcsAnnouncement::dispatch(
                        (int) $user->getKey(),
                        (int) $user->whmcs_customer_id,
                        $event->event_id,
                        $announcement->title,
                        $message,
                    );
                }
            });

        $this->finish($event, 'processed');
    }
}
