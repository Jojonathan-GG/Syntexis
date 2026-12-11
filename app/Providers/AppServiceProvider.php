<?php

namespace App\Providers;

use App\Models\Organization;
use App\Services\Ai\AiProviderResolver;
use App\Services\Dashboard\AiDashboardCuratorAiResolver;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The AI dashboard curator resolves its provider through this seam so
        // tests and decorators can swap the AI service wholesale. The resolver
        // applies the managed-AI fallback, opt-out and daily cap for it.
        $this->app->bind(AiDashboardCuratorAiResolver::class, AiProviderResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Billing is organization-scoped: subscriptions belong to a workspace.
        Cashier::useCustomerModel(Organization::class);

        // Stripe webhooks are handled by our own subclass, registered in
        // routes/web.php outside the `web` group (no CSRF, signature-verified).
        Cashier::ignoreRoutes();
    }
}
