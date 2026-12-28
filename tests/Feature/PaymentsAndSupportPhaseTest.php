<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesWhmcsHttp;
use Tests\TestCase;

class PaymentsAndSupportPhaseTest extends TestCase
{
    use FakesWhmcsHttp;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'whmcs.url' => 'https://billing.example/whmcs',
            'whmcs.api_identifier' => 'identifier',
            'whmcs.api_secret' => 'secret',
            'whmcs.support_department_ids' => [1],
        ]);

        Cache::flush();
        $this->fakeWhmcsHttp();
    }

    public function test_support_ticket_form_prefills_context_and_customer_can_close_ticket(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/support/tickets/create?subject='.urlencode('Service change request: Business Hosting').'&message='.urlencode("Hello,\n\nPlease change my plan."))
            ->assertOk()
            ->assertSee('Service change request: Business Hosting')
            ->assertSee('Please change my plan.')
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->get('/support/tickets/6001')
            ->assertOk()
            ->assertSee('Close ticket')
            ->assertSee('Reply to this ticket')
            ->assertDontSee('WHMCS');

        $this->actingAs($user)
            ->post('/support/tickets/6001/close')
            ->assertRedirect(route('support.tickets.show', 6001))
            ->assertSessionHas('status', 'The ticket was closed.');

        $this->actingAs($user)
            ->get('/support/tickets/6001')
            ->assertOk()
            ->assertSee('This ticket is closed')
            ->assertDontSee('Reply to this ticket')
            ->assertDontSee('Close ticket')
            ->assertDontSee('WHMCS');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['action'] ?? '') === 'UpdateTicket'
                && (int) $data['ticketid'] === 6001
                && $data['status'] === 'Closed';
        });

        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        $this->actingAs($otherUser)
            ->post('/support/tickets/6003/close')
            ->assertRedirect();

        $this->actingAs($otherUser)
            ->get('/support/tickets/6003')
            ->assertNotFound();
    }

    public function test_customer_can_refresh_payment_status_and_manage_owned_tickets(): void
    {
        $user = User::factory()->provisioned()->create(['whmcs_customer_id' => 1001]);

        $this->actingAs($user)
            ->get('/payments')
            ->assertOk()
            ->assertSee('Available payment methods')
            ->assertSee('PayPal')
            ->assertSee('Invoices needing attention')
            ->assertSee('Overdue')
            ->assertSee('Transaction history');

        $this->actingAs($user)
            ->post('/payments/refresh')
            ->assertRedirect(route('payments.index'));

        $this->actingAs($user)
            ->get('/support/tickets')
            ->assertOk()
            ->assertSee('Cannot access hosting control panel')
            ->assertSee('SSL certificate installed');

        $this->actingAs($user)
            ->post('/support/tickets', [
                'department_id' => 1,
                'subject' => 'Question about my hosting plan',
                'priority' => 'Medium',
                'message' => 'Please help me understand the plan features.',
            ])
            ->assertRedirect(route('support.tickets.show', 6004));

        $this->actingAs($user)
            ->get('/support/tickets/6004')
            ->assertOk()
            ->assertSee('Question about my hosting plan')
            ->assertSee('Please help me understand the plan features.');

        $this->actingAs($user)
            ->post('/support/tickets/6004/replies', [
                'message' => 'I have an additional detail to add to my question.',
            ])
            ->assertRedirect(route('support.tickets.show', 6004));

        $this->actingAs($user)
            ->get('/support/tickets/6004')
            ->assertOk()
            ->assertSee('I have an additional detail to add to my question.')
            ->assertDontSee('Private staff note; must never appear in the customer portal.');

        $otherUser = User::factory()->provisioned()->create(['whmcs_customer_id' => 1002]);

        $this->actingAs($otherUser)
            ->get('/support/tickets/6001')
            ->assertNotFound();
    }
}
