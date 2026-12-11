<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RobotsController extends Controller
{
    /**
     * One robots file per host, because a static file in `public/` is served
     * before PHP runs and cannot tell the marketing host from the app host.
     *
     * The app host is entirely authenticated, so nothing on it should be
     * indexed. When no marketing domain is configured (local development),
     * the single host is treated as the marketing host.
     */
    public function __invoke(Request $request): Response
    {
        // An empty MARKETING_DOMAIN means one host serving everything (tests,
        // local development), so that single host is the marketing host.
        $marketingDomain = (string) config('app.domains.marketing');

        if (filled($marketingDomain) && $request->getHost() !== $marketingDomain) {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']);
        }

        $robots = "User-agent: *\nAllow: /\n\nSitemap: ".route('sitemap')."\n";

        return response($robots, 200, ['Content-Type' => 'text/plain']);
    }
}
