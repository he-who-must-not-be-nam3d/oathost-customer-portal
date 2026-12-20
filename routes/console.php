<?php

use App\Jobs\DispatchPendingWhmcsEvents;
use App\Jobs\DispatchWhmcsReconciliation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// Housekeeping for queue records. Requires `schedule:run` every minute in deployment.
Schedule::command('queue:prune-failed --hours=336')->daily();
Schedule::command('queue:prune-batches --hours=48')->daily();

if (config('whmcs.sync.enabled')) {
    Schedule::job(new DispatchWhmcsReconciliation)
        ->hourly()
        ->withoutOverlapping(55)
        ->onOneServer();
}

if (config('whmcs.hook_secret')) {
    Schedule::job(new DispatchPendingWhmcsEvents)
        ->everyTenMinutes()
        ->withoutOverlapping(9)
        ->onOneServer();

    Schedule::call(static function (): void {
        $retentionDays = max(30, (int) config('whmcs.hook_event_retention_days', 90));

        DB::table('whmcs_events')
            ->whereIn('status', ['processed', 'ignored'])
            ->whereNotNull('processed_at')
            ->where('processed_at', '<', now()->subDays($retentionDays))
            ->delete();
    })->weekly()->name('prune-processed-whmcs-events')->withoutOverlapping(60)->onOneServer();
}
