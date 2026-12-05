<?php

namespace App\Services\Dashboard;

use App\Services\Ai\AiService;

interface AiDashboardCuratorAiResolver
{
    /**
     * Resolve the AI service for an organization, or null when AI is not
     * configured (the curator then no-ops).
     */
    public function resolve(int $organizationId): ?AiService;
}
