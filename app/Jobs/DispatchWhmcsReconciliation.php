<?php

namespace App\Jobs;

use App\Enums\ProvisioningStatus;
use App\Models\User;
use App\Services\WHMCS\WhmcsSyncTracker;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class DispatchWhmcsReconciliation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function uniqueId(): string
    {
        return 'whmcs-reconciliation:batch';
    }

    public function handle(WhmcsSyncTracker $tracker): void
    {
        if (! config('whmcs.sync.enabled', false)) {
            return;
        }

        $interval = max(1, (int) config('whmcs.sync.reconcile_interval_hours', 24));
        $limit = max(1, min((int) config('whmcs.sync.reconcile_batch_size', 25), 100));
        $cutoff = now()->subHours($interval);
        $users = User::query()
            ->where('whmcs_provisioning_status', ProvisioningStatus::Provisioned->value)
            ->whereNotNull('whmcs_customer_id')
            ->where('whmcs_customer_id', '>', 0)
            ->whereDoesntHave('whmcsSyncStates', function ($query) use ($cutoff): void {
                $query->where('resource', 'dashboard')
                    ->where('status', '!=', 'failed')
                    ->where('attempted_at', '>=', $cutoff);
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($users as $user) {
            $customerId = (int) $user->whmcs_customer_id;

            try {
                $tracker->queued($user, $customerId, 'dashboard');
                SynchronizeWhmcsCustomer::dispatch((int) $user->getKey(), $customerId);
            } catch (Throwable $exception) {
                $tracker->failed($user, $customerId, 'dashboard', $exception);
                Log::warning('WHMCS reconciliation job could not be dispatched.', [
                    'user_id' => $user->getKey(),
                    'exception' => $exception::class,
                ]);
            }
        }
    }
}
