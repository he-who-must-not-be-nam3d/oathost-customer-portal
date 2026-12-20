<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_reports_up(): void
    {
        $this->getJson('/up')
            ->assertOk()
            ->assertExactJson(['status' => 'up', 'checks' => ['database' => 'ok', 'redis' => 'ok']]);
    }

    public function test_reports_database_failure_without_leaking_details(): void
    {
        config(['app.debug' => true, 'database.connections.pgsql.port' => 1]);
        DB::purge();

        $this->getJson('/up')
            ->assertStatus(503)
            ->assertExactJson(['status' => 'down', 'checks' => ['database' => 'fail', 'redis' => 'ok']]);
    }

    public function test_reports_redis_failure(): void
    {
        Redis::shouldReceive('connection')->andThrow(new \RuntimeException('secret detail'));

        $this->getJson('/up')
            ->assertStatus(503)
            ->assertJsonPath('checks.redis', 'fail')
            ->assertDontSee('secret detail');
    }
}
