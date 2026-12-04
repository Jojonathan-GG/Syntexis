<?php

namespace App\Http\Controllers;

use App\Http\Requests\AiChatRequest;
use App\Http\Requests\UpdateAiSettingsRequest;
use App\Models\AiSetting;
use App\Models\Organization;
use App\Services\Ai\AiException;
use App\Services\Ai\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Ai/Index', [
            'configured' => (new AiService)->isConfigured(),
        ]);
    }

    public function update(UpdateAiSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if (blank($validated['api_key'] ?? null)) {
            unset($validated['api_key']);
        }

        $settings = AiSetting::current() ?? new AiSetting([
            'organization_id' => Organization::currentId(),
        ]);

        $settings->fill($validated)->save();

        return back()->with('success', 'AI settings saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        try {
            (new AiService)->testConnection();
        } catch (AiException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'AI provider connected successfully.');
    }

    public function chat(AiChatRequest $request): StreamedResponse
    {
        $service = new AiService;

        abort_unless($service->isConfigured(), 422, 'AI is not configured yet.');

        $messages = $request->validated('messages');

        return response()->stream(function () use ($service, $messages): void {
            try {
                $service->run($messages, true, function (string $delta): void {
                    echo 'event: token'.PHP_EOL;
                    echo 'data: '.json_encode(['delta' => $delta]).PHP_EOL.PHP_EOL;

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }

                    flush();
                });

                echo 'event: done'.PHP_EOL;
                echo 'data: {}'.PHP_EOL.PHP_EOL;
            } catch (AiException $exception) {
                echo 'event: error'.PHP_EOL;
                echo 'data: '.json_encode(['message' => $exception->getMessage()]).PHP_EOL.PHP_EOL;
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function analyze(Request $request): JsonResponse
    {
        try {
            return response()->json((new AiService)->analyze());
        } catch (AiException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }
    }
}
