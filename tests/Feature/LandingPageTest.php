<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_inertia_payload_carries_plans_from_config(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Landing/Index')
            ->has('plans', 3)
            ->where('plans.0.label', 'Pro')
            ->where('plans.0.monthly', 19)
        );
    }

    public function test_landing_page_passes_only_the_paid_tiers_in_display_order(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('plans', fn ($plans) => $plans->pluck('key')->all() === ['pro', 'pro_plus', 'apex'])
            ->where('plans.1.label', 'Pro Plus')
            ->where('plans.2.label', 'Apex')
            ->where('plans.2.monthly', 50)
        );
    }

    public function test_plan_feature_bullets_come_from_config_verbatim(): void
    {
        // The pricing cards print `features` as-is, so config is the copy deck.
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('plans.0.features', config('plans.plans.pro.features'))
            ->where('plans.1.features', config('plans.plans.pro_plus.features'))
            ->where('plans.2.features', config('plans.plans.apex.features'))
        );
    }

    public function test_the_most_expensive_tier_advertises_at_least_as_much_as_the_cheaper_tiers(): void
    {
        $plans = config('plans.plans');

        $this->assertGreaterThanOrEqual(count($plans['pro']['features']), count($plans['apex']['features']));
        $this->assertGreaterThanOrEqual(count($plans['pro_plus']['features']), count($plans['apex']['features']));
        $this->assertContains('Weekly digest email', $plans['apex']['features']);
    }

    public function test_guests_see_the_marketing_page_unauthenticated(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('authUser', false));
    }

    public function test_hero_states_the_lowest_paid_price_from_config(): void
    {
        // The hero and closing CTA print this number; it must track config, not copy.
        $response = $this->get('/');

        $response->assertInertia(fn (Assert $page) => $page->where('fromPrice', 19));
    }
}
