<?php

namespace Tests\Feature;

use App\Livewire\System\FrameworkCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_boots(): void
    {
        $this->assertTrue($this->app->isBooted());
    }

    public function test_database_connects_and_migrations_run(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('failed_jobs'));
    }

    public function test_redis_connects(): void
    {
        Redis::set('foundation', 'ok');

        $this->assertSame('ok', Redis::get('foundation'));

        Redis::del('foundation');
    }

    public function test_page_renders_with_livewire_and_security_headers(): void
    {
        $this->withoutVite()
            ->get('/')
            ->assertOk()
            ->assertSeeLivewire(FrameworkCheck::class)
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_livewire_component_responds_to_interaction(): void
    {
        Livewire::test(FrameworkCheck::class)
            ->assertSet('count', 0)
            ->call('increment')
            ->assertSet('count', 1);
    }
}
