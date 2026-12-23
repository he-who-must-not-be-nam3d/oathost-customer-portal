<?php

namespace App\Jobs;

use App\Enums\SectionStatus;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Models\User;
use App\Services\Dashboard\DashboardDataService;
use App\Services\Dashboard\DashboardSnapshot;
use App\Services\WHMCS\WhmcsContactSyncService;
use App\Services\WHMCS\WhmcsSyncTracker;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SynchronizeWhmcsCustomer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 180;

    public int $uniqueFor = 7200;

    public function __construct(
        public int $userId,
        public int $customerId,
    ) {}

    public function uniqueId(): string
    {
        return 'whmcs-sync:'.$this->userId.':'.$this->customerId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 300, 900];
    }

    public function handle(
        DashboardDataService $dashboard,
        WhmcsDashboardReader $reader,
        WhmcsContactSyncService $contacts,
        WhmcsSyncTracker $syncTracker,
    ): void {
        $user = User::query()->find($this->userId);

        if (
            $user === null
            || ! $user->isProvisioned()
            || $user->whmcs_customer_id !== $this->customerId
            || $this->customerId <= 0
        ) {
            return;
        }

        $contact = $reader->customerContact($this->customerId);
        $contactKey = hash('sha256', json_encode($contact->localAttributes + ['email' => $contact->email], JSON_THROW_ON_ERROR));
        $contacts->sync($user, $contact, 'reconcile:'.$contactKey);
        $syncTracker->succeeded($user, $this->customerId, 'customer');

        $dashboard->forget($user);
        $snapshot = $dashboard->refresh($user);

        if ($snapshot === null) {
            throw new RuntimeException('WHMCS customer synchronization could not acquire its refresh lock.');
        }

        foreach (DashboardSnapshot::SECTION_KEYS as $key) {
            if (in_array($snapshot->section($key)->status, [SectionStatus::Error, SectionStatus::Stale], true)) {
                throw new RuntimeException('One or more WHMCS customer resources could not be refreshed.');
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        $user = User::query()->find($this->userId);

        if ($user !== null && $user->whmcs_customer_id === $this->customerId) {
            app(WhmcsSyncTracker::class)->failed($user, $this->customerId, 'dashboard', $exception);
        }

        Log::warning('WHMCS customer synchronization exhausted its retry attempts.', [
            'user_id' => $this->userId,
            'customer_id' => $this->customerId,
            'exception' => $exception !== null ? $exception::class : null,
        ]);
    }
}
