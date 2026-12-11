<?php

namespace Tests\Feature;

use App\Support\MarketingPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapAndRobotsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_every_marketing_page_once(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $body = $response->getContent();

        foreach (MarketingPages::paths() as $routeName) {
            // Match the whole <loc> element: the landing URL is a prefix of every
            // other URL, so a bare substring count would be wrong for it.
            $this->assertSame(1, substr_count($body, '<loc>'.route($routeName).'</loc>'), "Sitemap is missing {$routeName}.");
        }
    }

    public function test_sitemap_covers_the_five_new_pages(): void
    {
        $body = $this->get('/sitemap.xml')->getContent();

        foreach (['/features', '/integrations', '/security', '/about', '/changelog'] as $path) {
            $this->assertStringContainsString($path, $body);
        }
    }

    public function test_marketing_host_robots_allows_crawling_and_names_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringContainsString('Allow: /', $response->getContent());
        $this->assertStringContainsString(route('sitemap'), $response->getContent());
    }

    public function test_app_host_robots_disallows_crawling(): void
    {
        config(['app.domains.marketing' => 'test.local']);

        $this->get('http://app.test.local/robots.txt')
            ->assertOk()
            ->assertSeeText('Disallow: /')
            ->assertDontSee('Sitemap:');
    }
}
