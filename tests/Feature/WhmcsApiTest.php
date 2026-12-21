<?php

namespace Tests\Feature;

use App\Integrations\WHMCS\WhmcsApi;
use App\Integrations\WHMCS\WhmcsApiException;
use App\Integrations\WHMCS\WhmcsCustomerProvisioner;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WhmcsApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://whmcs.example',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.timeout' => 5,
        ]);
    }

    public function test_add_client_sends_credentials_and_customer_fields(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'clientid' => 77,
            ]),
        ]);

        $clientId = app(WhmcsApi::class)->addClient([
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'email' => 'jane@example.com',
            'address1' => '1 Example Street',
            'city' => 'Example City',
            'state' => 'Example State',
            'postcode' => '12345',
            'country' => 'US',
            'phonenumber' => '+1 555 0100',
            'password2' => 'generated-password',
            'noemail' => true,
        ]);

        $this->assertSame(77, $clientId);

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return $request->url() === 'https://whmcs.example/includes/api.php'
                && $data['action'] === 'AddClient'
                && $data['identifier'] === 'identifier'
                && $data['secret'] === 'secret'
                && $data['responsetype'] === 'json'
                && $data['email'] === 'jane@example.com'
                && $data['noemail'] === true;
        });
    }

    public function test_find_client_id_by_email_reads_client_id(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'client' => ['id' => 42],
            ]),
        ]);

        $this->assertSame(42, app(WhmcsApi::class)->findClientIdByEmail('jane@example.com'));
    }

    public function test_missing_whmcs_configuration_fails(): void
    {
        config(['whmcs.url' => null]);

        $this->expectException(RuntimeException::class);

        app(WhmcsApi::class)->call('GetClientsDetails');
    }

    public function test_api_error_result_throws_exception(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'error',
                'message' => 'Invalid API credentials.',
            ]),
        ]);

        $this->expectException(WhmcsApiException::class);

        app(WhmcsApi::class)->callOrFail('GetClientsDetails');
    }

    public function test_provisioner_reuses_an_existing_client_by_email(): void
    {
        Http::fake([
            'https://whmcs.example/includes/api.php' => Http::response([
                'result' => 'success',
                'client' => ['id' => 31],
            ]),
        ]);

        $user = User::factory()->make(['email' => 'jane@example.com']);
        $provisioner = new WhmcsCustomerProvisioner(app(WhmcsApi::class));

        $this->assertSame(31, $provisioner->provision($user));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->data()['action'] === 'GetClientsDetails');
    }

    public function test_provisioner_creates_a_client_when_none_exists(): void
    {
        Http::fake(function ($request) {
            $action = $request->data()['action'] ?? null;

            if ($action === 'GetClientsDetails') {
                return Http::response(['result' => 'error', 'message' => 'Not found']);
            }

            return Http::response(['result' => 'success', 'clientid' => 55]);
        });

        $user = User::factory()->make([
            'email' => 'jane@example.com',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'address1' => '1 Example Street',
            'city' => 'Example City',
            'state' => 'Example State',
            'postcode' => '12345',
            'country' => 'US',
            'phonenumber' => '+1 555 0100',
        ]);

        $provisioner = new WhmcsCustomerProvisioner(app(WhmcsApi::class));

        $this->assertSame(55, $provisioner->provision($user));
        Http::assertSentCount(2);
        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return $data['action'] === 'AddClient'
                && $data['firstname'] === 'Jane'
                && $data['phonenumber'] === '+1.5550100'
                && $data['password2'] !== ''
                && $data['noemail'] === true;
        });
    }

    public function test_provisioner_reconciles_after_a_lost_add_client_response(): void
    {
        $getDetailsCalls = 0;

        Http::fake(function ($request) use (&$getDetailsCalls) {
            $action = $request->data()['action'] ?? null;

            if ($action === 'GetClientsDetails') {
                $getDetailsCalls++;

                if ($getDetailsCalls === 1) {
                    return Http::response(['result' => 'error', 'message' => 'Not found']);
                }

                return Http::response(['result' => 'success', 'client' => ['id' => 88]]);
            }

            return Http::response(['result' => 'error', 'message' => 'Server error'], 500);
        });

        $user = User::factory()->make([
            'email' => 'jane@example.com',
            'firstname' => 'Jane',
            'lastname' => 'Doe',
            'address1' => '1 Example Street',
            'city' => 'Example City',
            'state' => 'Example State',
            'postcode' => '12345',
            'country' => 'US',
            'phonenumber' => '+1 555 0100',
        ]);

        $provisioner = new WhmcsCustomerProvisioner(app(WhmcsApi::class));

        $this->assertSame(88, $provisioner->provision($user));
        Http::assertSentCount(3);
    }
}
