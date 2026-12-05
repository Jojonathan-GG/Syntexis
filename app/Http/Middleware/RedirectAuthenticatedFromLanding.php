<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectAuthenticatedFromLanding
{
    /**
     * Send signed-in visitors from the marketing page to the app dashboard.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return $next($request);
        }

        return redirect()->to($this->dashboardUrl($request));
    }

    /**
     * Absolute dashboard URL on the configured app domain.
     */
    private function dashboardUrl(Request $request): string
    {
        $domain = rtrim((string) config('app.domains.app'), '/');

        if ($domain === '') {
            return route('dashboard');
        }

        // Every environment but local is served over HTTPS; local dev keeps
        // whatever scheme the request arrived with.
        $scheme = app()->environment('local') ? $request->getScheme() : 'https';

        return $scheme.'://'.$domain.route('dashboard', absolute: false);
    }
}
