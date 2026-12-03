<?php

namespace App\Services\Ai\Tools;

use App\Models\Dataset;
use App\Models\Organization;
use App\Services\Ai\AiTool;

class GetDatasetsTool implements AiTool
{
    public function name(): string
    {
        return 'get_datasets';
    }

    public function description(): string
    {
        return 'List the workspace datasets with their record count and freshness timestamp.';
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
                    'description' => 'Maximum number of datasets to return (default 25, max 50).',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['datasets' => []];
        }

        $limit = max(1, min(50, (int) ($arguments['limit'] ?? 25)));

        $datasets = Dataset::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('record_count')
            ->limit($limit)
            ->get(['id', 'name', 'description', 'record_count', 'freshness_at'])
            ->toArray();

        return ['datasets' => $datasets];
    }
}
