<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Readiness check. Responds 200 when every dependency answers, 503 otherwise.
 * The body never contains error messages; details go to the log only.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'redis' => $this->check(function (): void {
                // Queue, cache and sessions use separate connections on the same server.
                Redis::connection('default')->ping();
            }),
        ];

        $healthy = ! in_array('fail', $checks, true);

        return response()
            ->json(['status' => $healthy ? 'up' : 'down', 'checks' => $checks], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable $e) {
            report($e);

            return 'fail';
        }
    }
}
