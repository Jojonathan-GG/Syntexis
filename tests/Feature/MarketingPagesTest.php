<?php

namespace Tests\Feature;

use App\Support\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_features_page_renders_for_a_guest(): void
    {
        $this->get('/features')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Landing/Features'));
    }

    public function test_features_page_carries_the_lowest_paid_price_from_config(): void
    {
        $this->get('/features')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('fromPrice', PlanCatalog::fromPrice()));
    }
}
