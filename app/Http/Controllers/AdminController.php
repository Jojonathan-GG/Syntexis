<?php

namespace App\Http\Controllers;

use App\Models\AiSetting;
use App\Services\Ai\AiService;

class AdminController extends Controller
{
    // Administration is presented as a tab inside Settings (ProfileController).

    /**
     * AI provider settings shape shared by the admin tab surface.
     *
     * @return array<string, mixed>
     */
    public static function aiSettingsProps(): array
    {
        $aiSettings = AiSetting::current();

        return [
            'provider' => $aiSettings?->provider,
            'base_url' => $aiSettings?->base_url,
            'model' => $aiSettings?->model,
            'is_enabled' => (bool) ($aiSettings?->is_enabled ?? false),
            'has_api_key' => filled($aiSettings?->api_key),
            'configured' => (new AiService($aiSettings))->isConfigured(),
        ];
    }
}
