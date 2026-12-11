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

    public function test_new_marketing_pages_resolve_without_domain_config(): void
    {
        config(['app.domains.app' => null, 'app.domains.marketing' => null]);

        foreach (['/features', '/integrations', '/security', '/about', '/changelog', '/sitemap.xml'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_new_marketing_pages_are_not_served_on_the_app_host(): void
    {
        $this->bootWithDomains(app: 'app.test.local', marketing: 'test.local');

        foreach (['/features', '/integrations', '/security', '/about', '/changelog'] as $path) {
            $this->get('http://app.test.local'.$path)->assertNotFound();
        }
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
        $this->bootWithDomains(app: 'app.test.local');

        $this->get('http://app.test.local/')
            ->assertRedirect('http://app.test.local/dashboard');
    }

    public function test_marketing_and_app_hosts_only_serve_their_own_routes(): void
    {
        $this->bootWithDomains(app: 'app.test.local', marketing: 'test.local');

        $this->get('http://test.local/')->assertOk();
        $this->get('http://test.local/contact')->assertOk();
        $this->get('http://app.test.local/contact')->assertNotFound();
        $this->get('http://test.local/dashboard')->assertNotFound();
        $this->get('http://test.local/login')->assertNotFound();
        $this->get('http://app.test.local/login')->assertOk();
    }

    public function test_auth_urls_point_at_the_app_domain(): void
    {
        $this->bootWithDomains(app: 'app.test.local', marketing: 'test.local');

        // Post-auth redirects are relative ('/dashboard'), so they only reach the
        // dashboard when the sign-in page itself lives on the app host.
        $this->assertSame('app.test.local', parse_url(route('login'), PHP_URL_HOST));
        $this->assertSame('app.test.local', parse_url(route('dashboard'), PHP_URL_HOST));
        $this->assertSame('test.local', parse_url(route('landing.index'), PHP_URL_HOST));
    }

    /**
     * Domains are read during route registration, so the env vars must be set
     * before rebooting the application.
     */
    private function bootWithDomains(string $app, ?string $marketing = null): void
    {
        putenv("APP_DOMAIN={$app}");
        $_ENV['APP_DOMAIN'] = $app;

        if ($marketing !== null) {
            putenv("MARKETING_DOMAIN={$marketing}");
            $_ENV['MARKETING_DOMAIN'] = $marketing;
        }

        $this->refreshApplication();
    }

    protected function tearDown(): void
    {
        putenv('APP_DOMAIN');
        putenv('MARKETING_DOMAIN');
        unset($_ENV['APP_DOMAIN'], $_ENV['MARKETING_DOMAIN']);

        parent::tearDown();
    }
}
