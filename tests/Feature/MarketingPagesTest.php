<?php

namespace Tests\Feature;

use App\Services\ConnectorCatalog;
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

    public function test_integrations_page_renders_for_a_guest(): void
    {
        $this->get('/integrations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Landing/Integrations')
                ->where('fromPrice', PlanCatalog::fromPrice())
            );
    }

    public function test_integrations_page_lists_exactly_the_catalog_connectors_in_catalog_order(): void
    {
        $this->get('/integrations')->assertInertia(fn ($page) => $page
            ->where('connectors', fn ($connectors) => $connectors->pluck('type')->all() === ConnectorCatalog::types())
            ->where('connectors', fn ($connectors) => $connectors->pluck('label')->all() === array_column(ConnectorCatalog::all(), 'label'))
        );
    }

    public function test_integrations_page_omits_connection_setup_fields(): void
    {
        // `fields` are setup detail for the app, not marketing copy.
        $this->get('/integrations')->assertInertia(fn ($page) => $page
            ->where('connectors', fn ($connectors) => $connectors->every(fn ($connector) => ! array_key_exists('fields', $connector)))
        );
    }

    public function test_security_page_renders_for_a_guest(): void
    {
        $this->get('/security')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Landing/Security')
                ->where('fromPrice', PlanCatalog::fromPrice())
            );
    }

    public function test_privacy_page_does_not_claim_connection_credentials_are_encrypted(): void
    {
        // Connection::config is a plain array cast, so the old claim was false. The
        // page is live legal copy: this guard means the sentence cannot come back
        // without the encryption cast landing first.
        $privacy = file_get_contents(resource_path('js/Pages/Landing/Legal/Privacy.vue'));

        $this->assertStringNotContainsString('credentials are encrypted', $privacy);
        $this->assertStringNotContainsString('stored encrypted', $privacy);
    }

    public function test_about_page_renders_for_a_guest(): void
    {
        $this->get('/about')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Landing/About'));
    }
}
