<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_returns_ok_for_guest(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_authenticated_user_is_redirected_from_landing_to_app(): void
    {
        config(['app.domains.app' => 'app.test.local']);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')
            ->assertRedirect('https://app.test.local/dashboard');
    }

    public function test_routes_resolve_without_domain_config(): void
    {
        config(['app.domains.app' => null, 'app.domains.marketing' => null]);

        $this->get('/')->assertOk();
        $this->get('/contact')->assertOk();
        $this->get('/terms')->assertOk();
        $this->get('/privacy')->assertOk();
    }

    public function test_redirect_target_uses_configured_app_domain(): void
    {
        config(['app.domains.app' => 'app.syntexis.test']);

        $user = User::factory()->create();

        $this->actingAs($user)->get('/')
            ->assertRedirect('https://app.syntexis.test/dashboard');
    }

    public function test_app_domain_root_redirects_to_dashboard(): void
    {
        $this->bootWithAppDomain('app.test.local');

        $this->get('http://app.test.local/')
            ->assertRedirect(route('dashboard'));
    }

    /**
     * The app-domain root only exists once a domain split is configured, and routes
     * are registered during boot, so the env var must be set before rebooting.
     */
    private function bootWithAppDomain(string $domain): void
    {
        putenv("APP_DOMAIN={$domain}");
        $_ENV['APP_DOMAIN'] = $domain;

        $this->refreshApplication();
    }

    protected function tearDown(): void
    {
        putenv('APP_DOMAIN');
        unset($_ENV['APP_DOMAIN']);

        parent::tearDown();
    }
}
