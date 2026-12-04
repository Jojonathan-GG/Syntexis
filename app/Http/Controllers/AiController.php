<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAiSettingsRequest;
use App\Models\AiSetting;
use App\Models\Organization;
use App\Services\Ai\AiException;
use App\Services\Ai\AiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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
}
