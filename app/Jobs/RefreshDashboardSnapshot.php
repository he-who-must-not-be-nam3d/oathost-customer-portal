<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Dashboard\DashboardDataService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshDashboardSnapshot implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function __construct(
        public int $userId,
        public int $customerId,
    ) {}

    public function uniqueId(): string
    {
        return 'dashboard-refresh:'.$this->userId.':'.$this->customerId;
    }

    public function handle(DashboardDataService $dashboard): void
    {
        $user = User::query()->find($this->userId);

        if (
            $user === null
            || ! $user->isProvisioned()
            || $user->whmcs_customer_id !== $this->customerId
        ) {
            return;
        }

        $dashboard->refresh($user);
    }
}
