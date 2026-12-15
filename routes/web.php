<?php

use App\Http\Controllers\A2uiActionController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\ConnectionUploadController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardCurationController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\DirectiveController;
use App\Http\Controllers\FeaturesController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\IntegrationsController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\NowPaymentsWebhookController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SchedulerController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Middleware\RedirectAuthenticatedFromLanding;
use App\Support\PlanCatalog;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Marketing domain
|--------------------------------------------------------------------------
|
| Public pages on the apex domain. An empty domain config registers the
| routes without a host constraint, so local development serves everything
| from one host.
|
*/
Route::domain(config('app.domains.marketing'))->group(function () {
    Route::get('/', [LandingController::class, 'index'])
        ->middleware(RedirectAuthenticatedFromLanding::class)
        ->name('landing.index');

    Route::get('pricing', [PricingController::class, 'index'])->name('pricing.index');

    Route::get('features', [FeaturesController::class, 'index'])->name('features.index');

    Route::get('integrations', [IntegrationsController::class, 'index'])->name('integrations.index');

    Route::get('security', fn () => Inertia::render('Landing/Security', [
        'fromPrice' => PlanCatalog::fromPrice(),
    ]))->name('security.index');

    Route::get('about', fn () => Inertia::render('Landing/About'))->name('about.index');

    Route::get('changelog', [ChangelogController::class, 'index'])->name('changelog.index');

    Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

    Route::get('contact', [ContactController::class, 'show'])->name('contact.show');
    Route::post('contact', [ContactController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('contact.store');

    Route::get('terms', fn () => Inertia::render('Landing/Legal/Terms'))->name('legal.terms');

    Route::get('privacy', fn () => Inertia::render('Landing/Legal/Privacy'))->name('legal.privacy');
});

/*
|--------------------------------------------------------------------------
| Application domain
|--------------------------------------------------------------------------
|
| Everything that existed before the marketing split, unchanged, served on
| the app subdomain. Auth routes live here too, so signing in only ever
| happens on the app host and post-auth redirects to '/dashboard' resolve.
|
*/
Route::domain(config('app.domains.app'))->group(function () {
    // Existing code paths (logout, account deletion, the breadcrumb home link)
    // still point at '/', which is the dashboard on the app host. Without a
    // configured app domain the landing page owns '/', so this is only
    // registered once the split is real.
    if (config('app.domains.app')) {
        Route::get('/', fn () => redirect()->route('dashboard'));
    }

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::post('dashboard/confirm', [DashboardCurationController::class, 'confirm'])->name('dashboard.confirm');
        Route::patch('dashboard/layout', [DashboardCurationController::class, 'updateLayout'])->name('dashboard.layout.update');
        Route::patch('dashboard/layout/nodes', [DashboardCurationController::class, 'updateNode'])->name('dashboard.layout.nodes');
        Route::post('dashboard/proposals/{proposal}/accept', [DashboardCurationController::class, 'acceptProposal'])->name('dashboard.proposals.accept');
        Route::post('dashboard/proposals/{proposal}/dismiss', [DashboardCurationController::class, 'dismissProposal'])->name('dashboard.proposals.dismiss');
        Route::post('dashboard/curate', [DashboardCurationController::class, 'curate'])->name('dashboard.curate');
        Route::post('dashboard/actions/{function}', A2uiActionController::class)->name('dashboard.actions.invoke');
        Route::delete('dashboard/widgets/{widgetId}', [DashboardCurationController::class, 'destroyWidget'])->name('dashboard.widgets.destroy');

        // Declared before the resource so 'uploads' is not bound as a connection id.
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('connections/uploads', [ConnectionUploadController::class, 'store'])
                ->name('connections.uploads.store');
            Route::delete('connections/uploads', [ConnectionUploadController::class, 'destroy'])
                ->name('connections.uploads.destroy');
        });

        Route::resource('connections', ConnectionController::class);
        Route::post('connections/{connection}/test', [ConnectionController::class, 'test'])
            ->name('connections.test');

        Route::resource('datasets', DatasetController::class)->only(['index', 'show']);

        Route::resource('pipelines', PipelineController::class);
        Route::post('pipelines/{pipeline}/run', [PipelineController::class, 'run'])
            ->name('pipelines.run');
        Route::post('pipelines/{pipeline}/toggle', [PipelineController::class, 'toggle'])
            ->name('pipelines.toggle');

        Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
        Route::patch('directives/{directive}', [DirectiveController::class, 'update'])->name('directives.update');
        Route::post('alerts/{alert}/acknowledge', [InsightController::class, 'acknowledge'])
            ->name('alerts.acknowledge');

        Route::get('admin', fn () => redirect()->route('profile.edit', ['tab' => 'admin']))
            ->middleware('admin')
            ->name('admin.index');

        Route::middleware('admin')->group(function () {
            // Billing and administration live as tabs inside Settings.
            Route::get('billing', fn () => redirect()->route('profile.edit', ['tab' => 'billing']))
                ->name('billing.index');
            Route::post('billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
            Route::post('billing/trial/decline', [BillingController::class, 'declineTrial'])->name('billing.trial.decline');
            Route::post('billing/cancel-gateway', [BillingController::class, 'cancelGatewaySubscription'])->name('billing.cancel-gateway');
            Route::post('billing/swap', [BillingController::class, 'swap'])->name('billing.swap');
            Route::get('billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
        });

        Route::middleware('admin')->group(function () {
            // AI provider settings live with billing and administration as admin tabs.
            Route::put('ai/settings', [AiController::class, 'update'])->name('ai.settings.update');
            Route::post('ai/test', [AiController::class, 'test'])->name('ai.test');
        });

        Route::get('ai', [AiController::class, 'index'])->name('ai.index');
        Route::post('ai/chat', [AiController::class, 'chat'])->name('ai.chat');
        Route::post('ai/chat/clear', [AiController::class, 'clearChat'])->name('ai.chat.clear');
        Route::post('ai/analyze', [AiController::class, 'analyze'])->name('ai.analyze');
        Route::get('ai/usage', [AiController::class, 'usage'])->name('ai.usage');
        Route::get('ai/digest', [AiController::class, 'digest'])->name('ai.digest');

        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
        Route::post('/profile/avatar', [ProfileController::class, 'storeAvatar'])->name('profile.avatar.store');
        Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
        Route::patch('/profile/appearance', [ProfileController::class, 'updateAppearance'])->name('profile.appearance');
        Route::patch('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications');
        Route::delete('/profile/sessions/{session}', [ProfileController::class, 'destroySession'])->name('profile.sessions.destroy');
        Route::delete('/profile/sessions', [ProfileController::class, 'destroyOtherSessions'])->name('profile.sessions.destroy-others');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    require __DIR__.'/auth.php';
});

// One robots file per host, written from config: a static file in public/ is
// served before PHP and cannot tell the marketing host from the app host.
Route::get('robots.txt', RobotsController::class)->name('robots');

// Stripe webhooks are signature-verified by Cashier's VerifyWebhookSignature
// middleware, so they are registered outside the `web` group (no CSRF token).
Route::post('stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->name('cashier.webhook');

// Gateway webhooks: authenticity comes from each provider's signature, not
// CSRF. Registered outside the `web` group for the same reason as Stripe's.
Route::post('webhooks/midtrans', MidtransWebhookController::class)->name('webhooks.midtrans');
Route::post('webhooks/nowpayments', NowPaymentsWebhookController::class)->name('webhooks.nowpayments');

// External cron (cron-job.org on Render's free tier) pings this every minute;
// the secret in the path is the gate. Registered outside domain groups so it
// works on any host.
Route::get('cron/{secret}', SchedulerController::class)->name('cron.run');
