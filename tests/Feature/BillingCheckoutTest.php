<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Cashier\Subscription;
use Stripe\ApiRequestor;
use Tests\Support\FakeStripeHttpClient;
use Tests\TestCase;

class BillingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private FakeStripeHttpClient $stripe;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cashier.key' => 'pk_test_key',
            'cashier.secret' => 'sk_test_key',
            'cashier.webhook.secret' => 'whsec_test',
        ]);

        $this->configureStripe();

        $this->stripe = new FakeStripeHttpClient;
        ApiRequestor::setHttpClient($this->stripe);

        $this->organization = Organization::factory()->create([
            'plan' => 'free',
            'stripe_id' => 'cus_test123',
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
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    public function test_an_unsubscribed_admin_can_start_a_checkout_session(): void
    {
        $this->stripe->expect('checkout/sessions', [
            'id' => 'cs_test_123',
            'object' => 'checkout.session',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
            'mode' => 'subscription',
            'payment_status' => 'unpaid',
            'status' => 'open',
        ]);

        $this->stripe->expect('customers/cus_test123', [
            'id' => 'cus_test123',
            'object' => 'customer',
            'invoice_settings' => ['default_payment_method' => null],
            'tax' => ['automatic_tax' => 'unsupported'],
        ]);

        $this->post('/billing/checkout', ['plan' => 'pro'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');
    }

    public function test_a_trial_workspace_can_start_a_checkout_session(): void
    {
        $this->organization->forceFill(['trial_ends_at' => now()->addDays(10)])->save();

        $this->stripe->expect('checkout/sessions', [
            'id' => 'cs_test_123',
            'object' => 'checkout.session',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
            'mode' => 'subscription',
            'payment_status' => 'unpaid',
            'status' => 'open',
        ]);

        $this->stripe->expect('customers/cus_test123', [
            'id' => 'cus_test123',
            'object' => 'customer',
            'invoice_settings' => ['default_payment_method' => null],
            'tax' => ['automatic_tax' => 'unsupported'],
        ]);

        $this->post('/billing/checkout', ['plan' => 'pro'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');
    }

    public function test_an_admin_with_a_subscription_cannot_start_a_second_checkout(): void
    {
        $this->subscribe('price_pro_test');

        $this->post('/billing/checkout', ['plan' => 'pro_plus'])->assertForbidden();
    }

    public function test_swapping_a_plan_keeps_exactly_one_subscription(): void
    {
        $this->subscribe('price_pro_test');

        $this->stripe->expect('subscriptions/sub_test_123', [
            'id' => 'sub_test_123',
            'object' => 'subscription',
            'status' => 'active',
            'customer' => 'cus_test123',
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_test_123',
                'object' => 'subscription_item',
                'stripe_product' => 'prod_test_apex',
                'price' => ['id' => 'price_apex_test', 'object' => 'price', 'product' => 'prod_test_apex'],
            ]]],
        ]);

        $this->post('/billing/swap', ['plan' => 'apex'])->assertRedirect();

        $this->assertSame(1, Subscription::where('organization_id', $this->organization->id)->count());
    }

    public function test_the_portal_redirects_to_stripe(): void
    {
        $this->stripe->expect('billing_portal/sessions', [
            'id' => 'bps_test_123',
            'object' => 'billing_portal.session',
            'url' => 'https://billing.stripe.com/p/session/test_123',
        ]);

        $this->get('/billing/portal')
            ->assertRedirect('https://billing.stripe.com/p/session/test_123');
    }

    public function test_billing_actions_degrade_when_stripe_is_not_configured(): void
    {
        config([
            'cashier.key' => null,
            'cashier.secret' => null,
            'plans.plans.pro.price' => null,
            'plans.plans.pro_plus.price' => null,
            'plans.plans.apex.price' => null,
        ]);

        $this->post('/billing/checkout', ['plan' => 'pro'])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_a_signed_webhook_updates_the_plan_and_records_an_audit_entry(): void
    {
        $payload = json_encode([
            'id' => 'evt_test_123',
            'object' => 'event',
            'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_test_123',
                'object' => 'subscription',
                'customer' => 'cus_test123',
                'status' => 'active',
                'metadata' => ['type' => 'default'],
                'cancel_at_period_end' => false,
                'items' => ['object' => 'list', 'data' => [[
                    'id' => 'si_test_123',
                    'object' => 'subscription_item',
                    'quantity' => 1,
                    'price' => ['id' => 'price_apex_test', 'object' => 'price', 'product' => 'prod_test_apex'],
                ]]],
            ]],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

        $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame('apex', $this->organization->fresh()->plan);
        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $this->organization->id,
            'action' => 'billing.plan_changed',
        ]);
    }

    public function test_an_active_subscription_webhook_ends_the_trial(): void
    {
        $this->organization->forceFill(['trial_ends_at' => now()->addDays(20)])->save();

        $payload = json_encode([
            'id' => 'evt_test_456',
            'object' => 'event',
            'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_test_456',
                'object' => 'subscription',
                'customer' => 'cus_test123',
                'status' => 'active',
                'metadata' => ['type' => 'default'],
                'cancel_at_period_end' => false,
                'items' => ['object' => 'list', 'data' => [[
                    'id' => 'si_test_456',
                    'object' => 'subscription_item',
                    'quantity' => 1,
                    'price' => ['id' => 'price_apex_test', 'object' => 'price', 'product' => 'prod_test_apex'],
                ]]],
            ]],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

        $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertNull($this->organization->fresh()->trial_ends_at);
    }

    public function test_reconcile_repairs_a_drifted_plan(): void
    {
        $this->subscribe('price_pro_test');
        $this->organization->forceFill(['plan' => 'free'])->save();

        $this->artisan('billing:reconcile')->assertSuccessful();

        $this->assertSame('pro', $this->organization->fresh()->plan);
    }

    private function configureStripe(): void
    {
        config([
            'plans.plans.pro.price' => 'price_pro_test',
            'plans.plans.pro_plus.price' => 'price_pro_plus_test',
            'plans.plans.apex.price' => 'price_apex_test',
        ]);
    }

    private function subscribe(string $price): Subscription
    {
        return $this->organization->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_123',
            'stripe_status' => 'active',
            'stripe_price' => $price,
            'quantity' => 1,
        ]);
    }
}
