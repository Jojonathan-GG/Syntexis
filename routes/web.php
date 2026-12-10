<?php

use App\Http\Controllers\AiController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\ConnectionUploadController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardCurationController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('dashboard/confirm', [DashboardCurationController::class, 'confirm'])->name('dashboard.confirm');
    Route::patch('dashboard/layout', [DashboardCurationController::class, 'updateLayout'])->name('dashboard.layout.update');
    Route::post('dashboard/widgets', [DashboardCurationController::class, 'storeWidget'])->name('dashboard.widgets.store');
    Route::delete('dashboard/widgets/{widgetId}', [DashboardCurationController::class, 'destroyWidget'])->name('dashboard.widgets.destroy');
    Route::post('dashboard/proposals/{proposal}/accept', [DashboardCurationController::class, 'acceptProposal'])->name('dashboard.proposals.accept');
    Route::post('dashboard/proposals/{proposal}/dismiss', [DashboardCurationController::class, 'dismissProposal'])->name('dashboard.proposals.dismiss');
    Route::post('dashboard/curate', [DashboardCurationController::class, 'curate'])->name('dashboard.curate');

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

// Stripe webhooks are signature-verified by Cashier's VerifyWebhookSignature
// middleware, so they are registered outside the `web` group (no CSRF token).
Route::post('stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->name('cashier.webhook');
