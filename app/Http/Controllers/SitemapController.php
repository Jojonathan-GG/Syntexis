<?php

namespace App\Http\Controllers;

use App\Support\MarketingPages;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Every public marketing URL, as absolute links built from route() so the
     * host follows the configured marketing domain in each environment.
     *
     * No lastmod: static pages have no honest modification date.
     */
    public function __invoke(): Response
    {
        $urls = array_map(
            fn (string $routeName): string => '<url><loc>'.e(route($routeName)).'</loc></url>',
            MarketingPages::paths(),
        );

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', $urls)
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
