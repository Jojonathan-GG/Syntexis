<?php

namespace Tests\Feature\Billing;

use App\Models\GatewaySubscription;
use App\Models\Organization;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GatewayBillingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'plan' => 'free',
        ]);
        $user = User::factory()->create([
            'organization_id' => $this->organization->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user);
        session(['current_organization_id' => $this->organization->id]);
    }

    protected function tearDown(): void
    {
        // Keep the suite hermetic: drop test key overrides.
        config([
            'services.midtrans.server_key' => env('MIDTRANS_SERVER_KEY'),
            'services.nowpayments.api_key' => env('NOWPAYMENTS_API_KEY'),
            'services.nowpayments.ipn_secret' => env('NOWPAYMENTS_IPN_SECRET'),
        ]);

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Entitlement resolution
    // ------------------------------------------------------------------

    public function test_an_active_gateway_subscription_grants_its_plan(): void
    {
        GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_key' => 'pro_plus',
            'status' => 'active',
            'period_ends_at' => now()->addDays(10),
        ]);

        $this->assertSame('pro_plus', PlanService::currentFor($this->organization));
    }

    public function test_pending_expired_and_canceled_rows_grant_nothing(): void
    {
        foreach (['pending', 'canceled', 'expired', 'past_due'] as $status) {
            GatewaySubscription::factory()->create([
                'organization_id' => $this->organization->id,
                'plan_key' => 'apex',
                'status' => $status,
                'period_ends_at' => now()->addDays(10),
            ]);
        }

        // The trial resolves 'pro' — assert the gateway rows granted no apex.
        $this->assertNotSame('apex', PlanService::currentFor($this->organization));
    }

    public function test_an_active_row_with_a_passed_period_grants_nothing(): void
    {
        GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_key' => 'apex',
            'status' => 'active',
            'period_ends_at' => now()->subDay(),
        ]);

        $this->assertNotSame('apex', PlanService::currentFor($this->organization));
    }

    // ------------------------------------------------------------------
    // Midtrans webhook
    // ------------------------------------------------------------------

    private function midtransNotification(array $overrides = []): array
    {
        return array_merge([
            'order_id' => 'syntexis-sub-1-abc12345',
            'status_code' => '200',
            'gross_amount' => '199000.00',
            'transaction_status' => 'settlement',
            'saved_token_id' => 'card-token-123',
        ], $overrides);
    }

    private function signMidtransNotification(array $notification): string
    {
        config(['services.midtrans.server_key' => 'test-server-key']);

        return hash(
            'sha512',
            $notification['order_id'].$notification['status_code'].$notification['gross_amount'].'test-server-key',
        );
    }

    public function test_a_settlement_activates_the_subscription_and_starts_recurring_billing(): void
    {
        $row = GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'midtrans',
            'plan_key' => 'pro',
            'status' => 'pending',
        ]);

        $notification = $this->midtransNotification(['order_id' => 'syntexis-sub-'.$this->organization->id.'-abc12345']);

        Http::fake([
            'api.sandbox.midtrans.com/v1/subscriptions' => Http::response(['id' => 'sub-mid-123'], 201),
        ]);

        $response = $this->postJson('/webhooks/midtrans', $notification + ['signature_key' => $this->signMidtransNotification($notification)]);

        $response->assertOk();

        $row->refresh();

        $this->assertSame('active', $row->status);
        $this->assertSame('sub-mid-123', $row->provider_subscription_id);
        $this->assertTrue($row->period_ends_at->isFuture());
        $this->assertSame('pro', PlanService::currentFor($this->organization));
    }

    public function test_an_invalid_midtrans_signature_is_rejected(): void
    {
        $notification = $this->midtransNotification();

        $response = $this->postJson('/webhooks/midtrans', $notification + ['signature_key' => str_repeat('0', 128)]);

        $response->assertStatus(403);
        $this->assertSame(0, GatewaySubscription::count());
    }

    public function test_a_denied_charge_cancels_the_row(): void
    {
        $row = GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'midtrans',
            'status' => 'pending',
            'provider_order_id' => 'syntexis-sub-'.$this->organization->id.'-abc12345',
        ]);

        $notification = $this->midtransNotification([
            'order_id' => 'syntexis-sub-'.$this->organization->id.'-abc12345',
            'transaction_status' => 'deny',
        ]);

        $this->postJson('/webhooks/midtrans', $notification + ['signature_key' => $this->signMidtransNotification($notification)]);

        $this->assertSame('canceled', $row->fresh()->status);
    }

    // ------------------------------------------------------------------
    // NOWPayments IPN
    // ------------------------------------------------------------------

    private function signedNowPaymentsBody(array $payment): string
    {
        config(['services.nowpayments.ipn_secret' => 'test-ipn-secret']);

        // Mirror NOWPayments' documented scheme: ksorted, slashes unescaped.
        ksort($payment);

        $sorted = json_encode($payment, JSON_UNESCAPED_SLASHES);

        return hash_hmac('sha512', $sorted, 'test-ipn-secret');
    }

    public function test_a_finished_crypto_payment_activates_and_extends_the_period(): void
    {
        $row = GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'nowpayments',
            'plan_key' => 'pro',
            'status' => 'pending',
        ]);

        $payment = [
            'payment_id' => 555,
            'invoice_id' => 9001,
            'order_id' => 'syntexis-crypto-'.$this->organization->id.'-abc12345',
            'payment_status' => 'finished',
            'actually_paid' => 0.001,
        ];

        $this->postJson('/webhooks/nowpayments', $payment, ['x-nowpayments-sig' => $this->signedNowPaymentsBody($payment)])
            ->assertOk();

        $row->refresh();

        $this->assertSame('active', $row->status);
        $this->assertTrue($row->period_ends_at->isFuture());
        $this->assertSame('pro', PlanService::currentFor($this->organization));
    }

    public function test_a_renewal_extends_from_the_period_end_not_from_today(): void
    {
        $this->freezeTime();

        $row = GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'nowpayments',
            'plan_key' => 'pro',
            'status' => 'active',
            'period_ends_at' => now()->addDays(10),
        ]);

        $payment = [
            'payment_id' => 556,
            'invoice_id' => 9002,
            'order_id' => 'syntexis-crypto-'.$this->organization->id.'-abc12345',
            'payment_status' => 'finished',
        ];

        $this->postJson('/webhooks/nowpayments', $payment, ['x-nowpayments-sig' => $this->signedNowPaymentsBody($payment)]);

        // Renewing with 10 days left buys 40 days from now, not 30.
        $this->assertSame(now()->addDays(40)->timestamp, $row->fresh()->period_ends_at->timestamp);
    }

    public function test_an_invalid_nowpayments_signature_is_rejected(): void
    {
        $payment = ['payment_id' => 1, 'order_id' => 'syntexis-crypto-1-x', 'payment_status' => 'finished'];

        $this->postJson('/webhooks/nowpayments', $payment, ['x-nowpayments-sig' => str_repeat('0', 128)])
            ->assertStatus(403);

        $this->assertSame(0, GatewaySubscription::count());
    }

    // ------------------------------------------------------------------
    // Checkout routing + cancel
    // ------------------------------------------------------------------

    public function test_checkout_routes_to_midtrans_when_configured(): void
    {
        config(['services.midtrans.server_key' => 'test-server-key']);

        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['redirect_url' => 'https://simulator.sandbox.midtrans.com/pay/x'], 201),
        ]);

        $this->post(route('billing.checkout'), ['plan' => 'pro', 'provider' => 'midtrans'])
            ->assertRedirect('https://simulator.sandbox.midtrans.com/pay/x');
    }

    public function test_checkout_without_midtrans_configuration_degrades(): void
    {
        config(['services.midtrans.server_key' => null]);

        $this->post(route('billing.checkout'), ['plan' => 'pro', 'provider' => 'midtrans'])
            ->assertSessionHas('error');
    }

    public function test_cancelling_a_gateway_subscription_sets_canceling(): void
    {
        config(['services.midtrans.server_key' => 'test-server-key']);

        $row = GatewaySubscription::factory()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'midtrans',
            'status' => 'active',
            'provider_subscription_id' => 'sub-mid-123',
        ]);

        Http::fake(['api.sandbox.midtrans.com/*' => Http::response([], 200)]);

        $this->post(route('billing.cancel-gateway'), ['provider' => 'midtrans'])
            ->assertSessionHasNoErrors();

        $this->assertSame('canceling', $row->fresh()->status);
    }

    public function test_the_midtrans_checkout_row_is_created_pending(): void
    {
        config(['services.midtrans.server_key' => 'test-server-key']);

        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response(['redirect_url' => 'https://simulator.sandbox.midtrans.com/pay/y'], 201),
        ]);

        $this->post(route('billing.checkout'), ['plan' => 'pro', 'provider' => 'midtrans']);

        $row = GatewaySubscription::query()->where('provider', 'midtrans')->firstOrFail();

        $this->assertSame('pending', $row->status);
        $this->assertSame('pro', $row->plan_key);
        $this->assertStringStartsWith('syntexis-sub-', $row->provider_order_id);
    }
}
