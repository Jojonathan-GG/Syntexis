<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureOrganizationContext;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render terminates TLS at its edge proxy; without trusting its
        // X-Forwarded-* headers Laravel sees plain HTTP — assets get http://
        // URLs (mixed content, blank pages) and cookies lose the Secure flag.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            EnsureOrganizationContext::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);

        // Stripe cannot send a CSRF token; Cashier's VerifyWebhookSignature
        // middleware authenticates the request instead.
        $middleware->validateCsrfTokens(except: [
            'stripe/webhook',
        ]);

        // The dropzone reads XSRF-TOKEN from the cookie to send X-XSRF-TOKEN,
        // which requires an unencrypted value (the standard Laravel AJAX setup).
        $middleware->encryptCookies(except: [
            'XSRF-TOKEN',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
