<?php

namespace App\Services\Ai\Tools;

use App\Models\Metric;
use App\Models\Organization;
use App\Services\Ai\AiTool;

class GetMetricsTool implements AiTool
{
    public function name(): string
    {
        return 'get_metrics';
    }

    public function description(): string
    {
        return 'List the workspace metrics with their category, value, unit and recent change percentage.';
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
                    'description' => 'Maximum number of metrics to return (default 25, max 50).',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['metrics' => []];
        }

        $limit = max(1, min(50, (int) ($arguments['limit'] ?? 25)));

        $metrics = Metric::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get(['id', 'key', 'name', 'category', 'value', 'unit', 'change_percent'])
            ->toArray();

        return ['metrics' => $metrics];
    }
}
