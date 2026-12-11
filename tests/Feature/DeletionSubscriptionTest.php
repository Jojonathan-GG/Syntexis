<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Stripe\ApiRequestor;
use Tests\Support\FakeStripeHttpClient;
use Tests\TestCase;

class DeletionSubscriptionTest extends TestCase
{
    use RefreshDatabase;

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
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    private function configureStripe(): void
    {
        config([
            'plans.plans.pro.price' => 'price_pro_test',
            'plans.plans.pro_plus.price' => 'price_pro_plus_test',
            'plans.plans.apex.price' => 'price_apex_test',
        ]);
    }

    public function test_deleting_the_sole_member_cancels_the_subscription(): void
    {
        $organization = Organization::factory()->create([
            'plan' => 'pro',
            'stripe_id' => 'cus_test123',
        ]);
        $subscription = $organization->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_123',
            'stripe_status' => 'active',
            'stripe_price' => 'price_pro_test',
            'quantity' => 1,
        ]);
        $subscription->items()->create([
            'stripe_id' => 'si_test_123',
            'stripe_product' => 'prod_test_pro',
            'stripe_price' => 'price_pro_test',
            'quantity' => 1,
        ]);

        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'password' => Hash::make('password'),
        ]);
        session(['current_organization_id' => $organization->id]);

        $this->stripe->expect('subscriptions/sub_test_123', [
            'id' => 'sub_test_123',
            'object' => 'subscription',
            'status' => 'active',
            'customer' => 'cus_test123',
            'cancel_at_period_end' => true,
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_test_123',
                'object' => 'subscription_item',
                'quantity' => 1,
                'current_period_end' => time() + 86400,
                'price' => ['id' => 'price_pro_test', 'object' => 'price', 'product' => 'prod_test_pro'],
            ]]],
        ]);

        $this->stripe->expect('subscription_items/si_test_123', [
            'id' => 'si_test_123',
            'object' => 'subscription_item',
            'quantity' => 1,
            'current_period_end' => time() + 86400,
            'current_period_start' => time(),
            'price' => ['id' => 'price_pro_test', 'object' => 'price', 'product' => 'prod_test_pro'],
        ]);

        $this->actingAs($user)->delete('/profile', ['password' => 'password']);

        $this->assertNotNull($subscription->fresh()->ends_at, 'Sole-member deletion must cancel the subscription.');
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_deleting_one_of_several_members_leaves_the_subscription_alone(): void
    {
        $organization = Organization::factory()->create([
            'plan' => 'pro',
            'stripe_id' => 'cus_test123',
        ]);
        $organization->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_test_123',
            'stripe_status' => 'active',
            'stripe_price' => 'price_pro_test',
            'quantity' => 1,
        ]);

        $leaving = User::factory()->create([
            'organization_id' => $organization->id,
            'password' => Hash::make('password'),
        ]);
        User::factory()->create(['organization_id' => $organization->id]);

        session(['current_organization_id' => $organization->id]);

        $this->actingAs($leaving)->delete('/profile', ['password' => 'password']);

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $organization->id,
            'stripe_status' => 'active',
        ]);
    }
}
