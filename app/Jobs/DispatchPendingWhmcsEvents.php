<?php

namespace App\Jobs;

use App\Models\WhmcsEvent;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class DispatchPendingWhmcsEvents implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'whmcs-pending-event-dispatcher';
    }

    public function handle(): void
    {
        $cutoff = now()->subMinutes(max(1, (int) config('whmcs.pending_event_retry_minutes', 10)));
        $events = WhmcsEvent::query()
            ->whereIn('status', ['pending', 'failed', 'processing'])
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('queued_at')->orWhere('queued_at', '<=', $cutoff);
            })
            ->orderBy('created_at')
            ->limit(100)
            ->get();

        foreach ($events as $event) {
            $claimed = WhmcsEvent::query()
                ->whereKey($event->event_id)
                ->whereIn('status', ['pending', 'failed', 'processing'])
                ->where(function ($query) use ($cutoff): void {
                    $query->whereNull('queued_at')->orWhere('queued_at', '<=', $cutoff);
                })
                ->update([
                    'status' => 'pending',
                    'queued_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($claimed === 0) {
                continue;
            }

            try {
                ProcessWhmcsEvent::dispatch($event->event_id)->afterCommit();
            } catch (Throwable $exception) {
                WhmcsEvent::query()->whereKey($event->event_id)->update([
                    'queued_at' => null,
                    'last_error' => $exception::class,
                    'updated_at' => now(),
                ]);

                Log::warning('Pending WHMCS hook event could not be re-dispatched.', [
                    'event_id' => $event->event_id,
                    'exception' => $exception::class,
                ]);
            }
        }
    }
}
