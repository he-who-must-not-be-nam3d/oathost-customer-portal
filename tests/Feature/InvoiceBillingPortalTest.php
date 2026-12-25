<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvoiceBillingPortalTest extends TestCase
{
    use RefreshDatabase;

    private const WHMCS_URL = 'https://whmcs.example';

    private const INVOICE_ID = 9101;

    private const CLIENT_ID = 1001;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.driver' => 'live',
            'whmcs.url' => self::WHMCS_URL,
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.timeout' => 5,
            'whmcs.connect_timeout' => 2,
        ]);
    }

    public function test_download_returns_owned_invoice_pdf_via_server_side_sso(): void
    {
        $pdf = "%PDF-1.7\ninvoice content\n%%EOF";
        $capturedDownloadCookie = null;

        Http::fake(function (Request $request) use ($pdf, &$capturedDownloadCookie) {
            $url = $request->url();

            if (str_ends_with($url, '/includes/api.php')) {
                return match ($request->data()['action'] ?? null) {
                    'GetInvoice' => Http::response($this->invoiceResponse()),
                    'CreateSsoToken' => Http::response([
                        'result' => 'success',
                        'access_token' => 'secret-access-token',
                        'redirect_url' => self::WHMCS_URL.'/oauth/singlesignon.php?access_token=secret-access-token',
                    ]),
                    default => Http::response(['result' => 'error', 'message' => 'Unexpected action'], 500),
                };
            }

            if (str_starts_with($url, self::WHMCS_URL.'/oauth/singlesignon.php?')) {
                return Http::response('', 200, [
                    'Set-Cookie' => 'WHMCS_SESSION=authenticated-session; Path=/; HttpOnly',
                ]);
            }

            if (str_starts_with($url, self::WHMCS_URL.'/dl.php?')) {
                $capturedDownloadCookie = implode('; ', $request->header('Cookie'));

                return Http::response($pdf, 200, ['Content-Type' => 'application/pdf']);
            }

            return Http::response('Unexpected request', 500);
        });

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $response = $this->actingAs($user)->get('/invoices/'.self::INVOICE_ID.'/download');

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="invoice-'.self::INVOICE_ID.'.pdf"')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertDontSee('secret-access-token', false)
            ->assertDontSee('singlesignon.php', false);

        $this->assertSame($pdf, $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));
        $this->assertStringContainsString('WHMCS_SESSION=authenticated-session', (string) $capturedDownloadCookie);
        $this->assertStringNotContainsString('secret-access-token', (string) $capturedDownloadCookie);

        Http::assertSent(fn (Request $request): bool => ($request->data()['action'] ?? null) === 'GetInvoice'
            && (int) $request->data()['invoiceid'] === self::INVOICE_ID);
        Http::assertSent(fn (Request $request): bool => ($request->data()['action'] ?? null) === 'CreateSsoToken'
            && (int) $request->data()['client_id'] === self::CLIENT_ID);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::WHMCS_URL.'/dl.php?')
            && str_contains($request->url(), 'type=i')
            && str_contains($request->url(), 'id='.self::INVOICE_ID));
    }

    public function test_download_rejects_an_sso_redirect_to_another_origin(): void
    {
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/includes/api.php')) {
                return match ($request->data()['action'] ?? null) {
                    'GetInvoice' => Http::response($this->invoiceResponse()),
                    'CreateSsoToken' => Http::response([
                        'result' => 'success',
                        'access_token' => 'secret-access-token',
                        'redirect_url' => 'https://attacker.example/oauth/singlesignon.php?access_token=secret-access-token',
                    ]),
                    default => Http::response(['result' => 'error'], 500),
                };
            }

            return Http::response('Unexpected request', 500);
        });

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $this->actingAs($user)
            ->get('/invoices/'.self::INVOICE_ID.'/download')
            ->assertStatus(503)
            ->assertSee('Invoice temporarily unavailable')
            ->assertDontSee('secret-access-token', false);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'attacker.example'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/dl.php'));
    }

    public function test_download_rejects_a_non_pdf_upstream_response(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_ends_with($url, '/includes/api.php')) {
                return match ($request->data()['action'] ?? null) {
                    'GetInvoice' => Http::response($this->invoiceResponse()),
                    'CreateSsoToken' => Http::response([
                        'result' => 'success',
                        'redirect_url' => self::WHMCS_URL.'/oauth/singlesignon.php?access_token=secret-access-token',
                    ]),
                    default => Http::response(['result' => 'error'], 500),
                };
            }

            if (str_starts_with($url, self::WHMCS_URL.'/oauth/singlesignon.php?')) {
                return Http::response('', 200);
            }

            if (str_starts_with($url, self::WHMCS_URL.'/dl.php?')) {
                return Http::response('<html>Login required</html>', 200, ['Content-Type' => 'text/html']);
            }

            return Http::response('Unexpected request', 500);
        });

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $this->actingAs($user)
            ->get('/invoices/'.self::INVOICE_ID.'/download')
            ->assertStatus(503)
            ->assertSee('Invoice temporarily unavailable')
            ->assertDontSee('<html>Login required</html>', false);
    }

    public function test_download_returns_not_found_without_sso_when_invoice_ownership_does_not_match(): void
    {
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/includes/api.php')) {
                return match ($request->data()['action'] ?? null) {
                    'GetInvoice' => Http::response([...$this->invoiceResponse(), 'userid' => self::CLIENT_ID + 1]),
                    default => Http::response(['result' => 'error'], 500),
                };
            }

            return Http::response('Unexpected request', 500);
        });

        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => self::CLIENT_ID]);

        $this->actingAs($user)
            ->get('/invoices/'.self::INVOICE_ID.'/download')
            ->assertNotFound();

        Http::assertNotSent(fn (Request $request): bool => ($request->data()['action'] ?? null) === 'CreateSsoToken');
    }

    public function test_download_redirects_unprovisioned_users_without_calling_whmcs(): void
    {
        Http::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/invoices/'.self::INVOICE_ID.'/download')
            ->assertRedirect(route('account.details.edit'));

        Http::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceResponse(): array
    {
        return [
            'result' => 'success',
            'invoiceid' => self::INVOICE_ID,
            'userid' => self::CLIENT_ID,
            'invoicenum' => 'INV-9101',
            'date' => '2026-12-01',
            'duedate' => '2026-12-08',
            'total' => '19.95',
            'balance' => '19.95',
            'status' => 'Unpaid',
            'currencycode' => 'USD',
            'paymentmethod' => 'banktransfer',
            'items' => ['item' => [[
                'type' => 'Hosting',
                'description' => 'Business Hosting',
                'amount' => '19.95',
                'taxed' => false,
            ]]],
        ];
    }
}
