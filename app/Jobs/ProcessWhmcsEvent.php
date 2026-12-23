<?php

namespace App\Jobs;

use App\Models\WhmcsEvent;
use App\Services\WHMCS\WhmcsEventProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessWhmcsEvent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    public function __construct(public string $eventId) {}

    public function uniqueId(): string
    {
        return 'whmcs-event:'.$this->eventId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15, 60, 180, 600];
    }

    public function handle(WhmcsEventProcessor $processor): void
    {
        $processor->process($this->eventId);
    }

    public function failed(?Throwable $exception): void
    {
        WhmcsEvent::query()->whereKey($this->eventId)->update([
            'status' => 'failed',
            'queued_at' => now(),
            'last_error' => $exception !== null ? $exception::class : 'Queue processing failed',
            'updated_at' => now(),
        ]);

        Log::warning('WHMCS hook event exhausted its retry attempts.', [
            'event_id' => $this->eventId,
            'exception' => $exception !== null ? $exception::class : null,
        ]);
    }
}
