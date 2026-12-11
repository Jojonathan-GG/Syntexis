<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PricingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pricing_page_lists_every_public_plan_from_config(): void
    {
        $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
            ->component('Landing/Pricing')
            ->has('plans', 4)
            ->where('plans.0.key', 'free')
            ->where('plans.1.key', 'pro')
            ->where('plans.1.monthly', 19)
            ->where('plans.3.key', 'apex')
            ->where('plans.3.monthly', 50)
            ->where('plans', fn ($plans) => ! $plans->pluck('key')->contains('internal'))
        );
    }

    public function test_plan_features_and_limits_come_from_config_verbatim(): void
    {
        $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
            ->where('plans.1.features', config('plans.plans.pro.features'))
            ->where('plans.2.limits', config('plans.plans.pro_plus.limits'))
        );
    }

    public function test_the_page_advertises_the_trial_and_the_cheapest_paid_price(): void
    {
        $this->get('/pricing')->assertInertia(fn (Assert $page) => $page
            ->where('trialDays', 30)
            ->where('fromPrice', 19)
            ->where('authUser', false)
            ->where('currentPlan', null)
            ->where('trialActive', false)
        );
    }

    public function test_a_signed_in_visitor_gets_their_current_plan(): void
    {
        $organization = Organization::factory()->create(['plan' => 'pro_plus']);
        $user = User::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($user)->get('/pricing')->assertInertia(fn (Assert $page) => $page
            ->where('authUser', true)
            ->where('currentPlan', 'pro_plus')
        );
    }
}
