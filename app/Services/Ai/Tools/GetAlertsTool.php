<?php

namespace App\Services\Ai\Tools;

use App\Models\Alert;
use App\Models\Organization;
use App\Services\Ai\AiTool;

class GetAlertsTool implements AiTool
{
    public function name(): string
    {
        return 'get_alerts';
    }

    public function description(): string
    {
        return 'List the workspace alerts and anomalies with severity, status and source.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'limit' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 50,
                    'description' => 'Maximum number of alerts to return (default 25, max 50).',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['alerts' => []];
        }

        $limit = max(1, min(50, (int) ($arguments['limit'] ?? 25)));

        $alerts = Alert::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'title', 'message', 'severity', 'status', 'source', 'created_at'])
            ->toArray();

        return ['alerts' => $alerts];
    }
}
