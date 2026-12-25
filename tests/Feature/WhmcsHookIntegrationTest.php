<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WhmcsEvent;
use App\Models\WhmcsSyncState;
use App\Services\WHMCS\WhmcsEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class WhmcsHookIntegrationTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://whmcs.example',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.hook_secret' => 'test-hook-secret-012345678901234567890123',
            'security.content_security_policy_enabled' => true,
        ]);

        Cache::flush();
        $this->fakeWhmcsHttp();
        Queue::fake();
    }

    public function test_signed_whmcs_event_is_authenticated_deduplicated_and_processed(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);
        $eventId = hash('sha256', 'invoice-created-4001');
        $body = json_encode([
            'event_id' => $eventId,
            'event' => 'invoice.created',
            'client_id' => 1001,
            'resource_type' => 'invoice',
            'resource_id' => '4001',
            'occurred_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp."\n".$body, (string) config('whmcs.hook_secret'));

        $this->withoutVite()
            ->get('/')
            ->assertOk()
            ->assertHeader('Content-Security-Policy')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->call('POST', '/hooks/whmcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_OATHOST_TIMESTAMP' => $timestamp,
            'HTTP_X_OATHOST_SIGNATURE' => $signature,
        ], $body)
            ->assertAccepted()
            ->assertJson(['accepted' => true, 'duplicate' => false]);

        $this->call('POST', '/hooks/whmcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_OATHOST_TIMESTAMP' => $timestamp,
            'HTTP_X_OATHOST_SIGNATURE' => $signature,
        ], $body)
            ->assertAccepted()
            ->assertJson(['accepted' => true, 'duplicate' => true]);

        $this->assertSame(1, WhmcsEvent::query()->count());

        $this->call('POST', '/hooks/whmcs', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_OATHOST_TIMESTAMP' => $timestamp,
            'HTTP_X_OATHOST_SIGNATURE' => str_repeat('0', 64),
        ], $body)->assertUnauthorized();

        app(WhmcsEventProcessor::class)->process($eventId);

        $this->assertSame('processed', WhmcsEvent::query()->findOrFail($eventId)->status);
        $this->assertSame('succeeded', WhmcsSyncState::query()
            ->where('user_id', $user->id)
            ->where('resource', 'invoices')
            ->value('status'));
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $user->id,
            'category' => 'billing',
        ]);
    }
}
