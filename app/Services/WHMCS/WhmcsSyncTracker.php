<?php

namespace App\Services\WHMCS;

use App\Models\User;
use App\Models\WhmcsSyncState;
use Illuminate\Support\Facades\DB;
use Throwable;

class WhmcsSyncTracker
{
    public function queued(User $user, int $customerId, string $resource): void
    {
        $this->mutate($user, $customerId, $resource, static function (WhmcsSyncState $state): void {
            $state->status = 'queued';
            $state->attempted_at = now();
            $state->last_error = null;
        });
    }

    public function succeeded(User $user, int $customerId, string $resource): void
    {
        $this->mutate($user, $customerId, $resource, static function (WhmcsSyncState $state): void {
            $state->status = 'succeeded';
            $state->attempted_at = now();
            $state->succeeded_at = now();
            $state->consecutive_failures = 0;
            $state->last_error = null;
        });
    }

    public function failed(User $user, int $customerId, string $resource, ?Throwable $exception = null): void
    {
        $this->mutate($user, $customerId, $resource, static function (WhmcsSyncState $state) use ($exception): void {
            $state->status = 'failed';
            $state->attempted_at = now();
            $state->consecutive_failures = (int) $state->consecutive_failures + 1;
            $state->last_error = $exception !== null ? $exception::class : 'Synchronization failed';
        });
    }

    private function mutate(User $user, int $customerId, string $resource, callable $update): void
    {
        DB::transaction(function () use ($user, $customerId, $resource, $update): void {
            $key = [
                'user_id' => $user->getKey(),
                'whmcs_customer_id' => $customerId,
                'resource' => $resource,
            ];
            $now = now();
            DB::table('whmcs_sync_states')->insertOrIgnore([
                ...$key,
                'status' => 'queued',
                'attempted_at' => $now,
                'succeeded_at' => null,
                'consecutive_failures' => 0,
                'last_error' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $state = WhmcsSyncState::query()->where($key)->lockForUpdate()->firstOrFail();
            $update($state);
            $state->save();
        });
    }
}
