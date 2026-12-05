<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_page_renders(): void
    {
        $this->get('/terms')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Landing/Legal/Terms'));
    }

    public function test_privacy_page_renders(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Landing/Legal/Privacy'));
    }

    public function test_legal_routes_are_exposed_to_the_client_for_footer_links(): void
    {
        // The footer is a Vue component and Inertia renders client-side, so the
        // links are only provable through Ziggy's route table, not the HTML.
        $response = $this->get('/');

        $response->assertOk();

        $routes = $response->viewData('page')['props']['ziggy']['routes'];

        $this->assertSame('terms', $routes['legal.terms']['uri']);
        $this->assertSame('privacy', $routes['legal.privacy']['uri']);
    }
}
