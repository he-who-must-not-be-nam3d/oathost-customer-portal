<?php

namespace App\Services\Dashboard;

use App\Enums\SectionStatus;
use App\Integrations\WHMCS\DTOs\Invoice;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Jobs\RefreshDashboardSnapshot;
use App\Models\User;
use App\Services\WHMCS\WhmcsSyncTracker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class DashboardDataService
{
    public const ERROR_MESSAGE = 'We could not refresh this information right now. Please try again shortly.';

    private const OUTSTANDING_INVOICE_STATUSES = ['Unpaid', 'Overdue', 'Payment Pending'];

    public function __construct(
        private WhmcsDashboardReader $reader,
        private WhmcsSyncTracker $syncTracker,
    ) {}

    public function forUser(User $user): DashboardSnapshot
    {
        $customerId = $this->customerId($user);
        $snapshot = $this->cachedSnapshot($user, $customerId);

        if ($snapshot === null) {
            $this->dispatchRefresh($user, $customerId);

            return DashboardSnapshot::loading();
        }

        if ($snapshot->needsRefresh($this->freshSeconds())) {
            $this->dispatchRefresh($user, $customerId);

            return $snapshot->markStale();
        }

        return $snapshot;
    }

    public function forget(User $user): void
    {
        $customerId = $this->customerId($user);

        Cache::forget($this->cacheKey($user, $customerId));
    }

    public function refresh(User $user): ?DashboardSnapshot
    {
        $customerId = $this->customerId($user);
        $lock = Cache::lock($this->lockKey($user, $customerId), $this->lockSeconds());

        if (! $lock->get()) {
            return null;
        }

        try {
            $existing = $this->cachedSnapshot($user, $customerId);
            $sections = [];

            foreach (DashboardSnapshot::SECTION_KEYS as $key) {
                $sections[$key] = $this->refreshSection(
                    $key,
                    $existing?->section($key),
                    $user,
                    $customerId,
                );
            }

            $syncComplete = true;

            foreach ($sections as $key => $section) {
                $resource = $this->resourceForSection($key);

                if (in_array($section->status, [SectionStatus::Ready, SectionStatus::Empty], true)) {
                    $this->recordSyncState(fn () => $this->syncTracker->succeeded($user, $customerId, $resource), $user);
                } else {
                    $syncComplete = false;
                    $this->recordSyncState(fn () => $this->syncTracker->failed($user, $customerId, $resource), $user);
                }
            }

            if ($syncComplete) {
                $this->recordSyncState(fn () => $this->syncTracker->succeeded($user, $customerId, 'dashboard'), $user);
            } else {
                $this->recordSyncState(fn () => $this->syncTracker->failed($user, $customerId, 'dashboard'), $user);
            }

            $snapshot = new DashboardSnapshot(
                sections: $sections,
                checkedAt: now(),
                updatedAt: $this->latestUpdatedAt($sections) ?? $existing?->updatedAt,
            );

            Cache::put(
                $this->cacheKey($user, $customerId),
                $snapshot->toArray(),
                $this->retentionSeconds(),
            );

            return $snapshot;
        } finally {
            $lock->release();
        }
    }

    private function refreshSection(string $key, ?DashboardSection $existing, User $user, int $customerId): DashboardSection
    {
        return match ($key) {
            DashboardSnapshot::CUSTOMER => $this->fetchSection(
                $key,
                $existing,
                null,
                fn (): array => $this->reader->customerSummary($customerId)->toArray(),
                (int) $user->getKey(),
            ),
            DashboardSnapshot::HOSTING => $this->fetchSection(
                $key,
                $existing,
                [],
                fn (): array => array_map(
                    fn ($service): array => $service->toArray(),
                    $this->reader->hostingServices($customerId, $this->limit('hosting')),
                ),
                (int) $user->getKey(),
            ),
            DashboardSnapshot::DOMAINS => $this->fetchSection(
                $key,
                $existing,
                [],
                fn (): array => array_map(
                    fn ($domain): array => $domain->toArray(),
                    $this->reader->domains($customerId, $this->limit('domains')),
                ),
                (int) $user->getKey(),
            ),
            DashboardSnapshot::INVOICES => $this->fetchSection(
                $key,
                $existing,
                [],
                fn (): array => $this->outstandingInvoices($customerId),
                (int) $user->getKey(),
            ),
            DashboardSnapshot::PAYMENTS => $this->fetchSection(
                $key,
                $existing,
                [],
                fn (): array => array_map(
                    fn ($payment): array => $payment->toArray(),
                    $this->reader->recentPayments($customerId, $this->limit('payments')),
                ),
                (int) $user->getKey(),
            ),
            DashboardSnapshot::TICKETS => $this->fetchSection(
                $key,
                $existing,
                [],
                fn (): array => array_map(
                    fn ($ticket): array => $ticket->toArray(),
                    $this->reader->openTickets($customerId, $this->limit('tickets')),
                ),
                (int) $user->getKey(),
            ),
            DashboardSnapshot::ANNOUNCEMENTS => $this->fetchSection(
                $key,
                $existing,
                [],
                fn (): array => array_map(
                    fn ($announcement): array => $announcement->toArray(),
                    $this->reader->announcements($this->limit('announcements')),
                ),
                (int) $user->getKey(),
            ),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function outstandingInvoices(int $customerId): array
    {
        $invoices = [];

        foreach (self::OUTSTANDING_INVOICE_STATUSES as $status) {
            foreach ($this->reader->invoices($customerId, $this->limit('invoices'), $status) as $invoice) {
                $invoices[$invoice->id] = $invoice;
            }
        }

        $invoices = array_values($invoices);

        usort($invoices, fn (Invoice $left, Invoice $right): int => ($right->dueDate?->getTimestamp() ?? 0) <=> ($left->dueDate?->getTimestamp() ?? 0));

        return array_map(
            fn (Invoice $invoice): array => $invoice->toArray(),
            array_slice($invoices, 0, $this->limit('invoices')),
        );
    }

    /**
     * @param  callable(): mixed  $fetch
     */
    private function fetchSection(
        string $key,
        ?DashboardSection $existing,
        mixed $empty,
        callable $fetch,
        int $userId,
    ): DashboardSection {
        try {
            $data = $fetch();
            $isEmpty = $data === null || $data === [] || $data === '';

            return new DashboardSection(
                status: $isEmpty ? SectionStatus::Empty : SectionStatus::Ready,
                data: $data,
                updatedAt: now(),
            );
        } catch (Throwable $exception) {
            Log::warning('Customer dashboard section refresh failed.', [
                'section' => $key,
                'user_id' => $userId,
                'exception' => $exception::class,
            ]);

            if ($existing !== null && $existing->hasData()) {
                return new DashboardSection(
                    status: SectionStatus::Stale,
                    data: $existing->data,
                    updatedAt: $existing->updatedAt,
                    error: self::ERROR_MESSAGE,
                );
            }

            return new DashboardSection(
                status: SectionStatus::Error,
                data: $empty,
                updatedAt: $existing?->updatedAt,
                error: self::ERROR_MESSAGE,
            );
        }
    }

    private function dispatchRefresh(User $user, int $customerId): void
    {
        try {
            $this->syncTracker->queued($user, $customerId, 'dashboard');
            RefreshDashboardSnapshot::dispatch($user->getKey(), $customerId);
        } catch (Throwable $exception) {
            $this->recordSyncState(
                fn () => $this->syncTracker->failed($user, $customerId, 'dashboard', $exception),
                $user,
            );
            Log::warning('Customer dashboard refresh could not be queued.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);
        }
    }

    private function resourceForSection(string $section): string
    {
        return match ($section) {
            DashboardSnapshot::CUSTOMER => 'customer',
            DashboardSnapshot::HOSTING => 'services',
            DashboardSnapshot::DOMAINS => 'domains',
            DashboardSnapshot::INVOICES => 'invoices',
            DashboardSnapshot::PAYMENTS => 'transactions',
            DashboardSnapshot::TICKETS => 'tickets',
            DashboardSnapshot::ANNOUNCEMENTS => 'announcements',
            default => 'dashboard',
        };
    }

    private function recordSyncState(callable $record, User $user): void
    {
        try {
            $record();
        } catch (Throwable $exception) {
            Log::warning('WHMCS synchronization status could not be recorded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);
        }
    }

    private function cachedSnapshot(User $user, int $customerId): ?DashboardSnapshot
    {
        $data = Cache::get($this->cacheKey($user, $customerId));

        if (! is_array($data)) {
            return null;
        }

        try {
            return DashboardSnapshot::fromArray($data);
        } catch (Throwable) {
            return null;
        }
    }

    private function customerId(User $user): int
    {
        if (! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            throw new RuntimeException('Customer dashboard requires a provisioned WHMCS customer.');
        }

        return $user->whmcs_customer_id;
    }

    private function cacheKey(User $user, int $customerId): string
    {
        return sprintf('dashboard:snapshot:user:%d:customer:%d', $user->getKey(), $customerId);
    }

    private function lockKey(User $user, int $customerId): string
    {
        return sprintf('dashboard:refresh:user:%d:customer:%d', $user->getKey(), $customerId);
    }

    private function freshSeconds(): int
    {
        return max(1, (int) config('dashboard.fresh_seconds', 300));
    }

    private function retentionSeconds(): int
    {
        return max(60, (int) config('dashboard.retention_seconds', 86400));
    }

    private function lockSeconds(): int
    {
        return max(1, (int) config('dashboard.lock_seconds', 120));
    }

    private function limit(string $key): int
    {
        return max(1, (int) config('dashboard.limits.'.$key, 10));
    }

    /**
     * @param  array<string, DashboardSection>  $sections
     */
    private function latestUpdatedAt(array $sections): ?CarbonImmutable
    {
        $latest = null;

        foreach ($sections as $section) {
            if ($section->updatedAt === null) {
                continue;
            }

            if ($latest === null || $section->updatedAt->greaterThan($latest)) {
                $latest = $section->updatedAt;
            }
        }

        return $latest;
    }
}
