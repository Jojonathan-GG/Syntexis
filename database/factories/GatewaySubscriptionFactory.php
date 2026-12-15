<?php

namespace Database\Factories;

use App\Models\GatewaySubscription;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatewaySubscription>
 */
class GatewaySubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'provider' => 'midtrans',
            'plan_key' => 'pro',
            'status' => 'active',
            'provider_subscription_id' => null,
            'provider_order_id' => 'order-'.$this->faker->regexify('[a-z0-9]{10}'),
            'period_ends_at' => now()->addDays(30),
        ];
    }
}
