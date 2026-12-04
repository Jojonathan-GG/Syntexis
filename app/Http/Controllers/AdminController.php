<?php

namespace App\Http\Controllers;

use App\Models\AiSetting;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiService;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(): Response
    {
        $aiSettings = AiSetting::current();

        return Inertia::render('Admin/Index', [
            'organization' => Organization::current(),
            'users' => User::where('organization_id', Organization::currentId())
                ->latest()
                ->get(['id', 'name', 'email', 'role', 'created_at']),
            'auditLogs' => AuditLog::with('user')->latest('created_at')->limit(30)->get(),
            'aiSettings' => [
                'provider' => $aiSettings?->provider,
                'base_url' => $aiSettings?->base_url,
                'model' => $aiSettings?->model,
                'is_enabled' => (bool) ($aiSettings?->is_enabled ?? false),
                'has_api_key' => filled($aiSettings?->api_key),
                'configured' => (new AiService($aiSettings))->isConfigured(),
            ],
        ]);
    }
}
