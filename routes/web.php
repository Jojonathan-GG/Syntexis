<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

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

    Route::get('admin', [AdminController::class, 'index'])->name('admin.index');

    Route::get('ai', [AiController::class, 'index'])->name('ai.index');
    Route::put('ai/settings', [AiController::class, 'update'])->name('ai.settings.update');
    Route::post('ai/test', [AiController::class, 'test'])->name('ai.test');
    Route::post('ai/chat', [AiController::class, 'chat'])->name('ai.chat');
    Route::post('ai/analyze', [AiController::class, 'analyze'])->name('ai.analyze');
    Route::get('ai/usage', [AiController::class, 'usage'])->name('ai.usage');
    Route::get('ai/digest', [AiController::class, 'digest'])->name('ai.digest');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
