<?php

namespace App\Services\Ai\Tools;

use App\Models\Organization;
use App\Models\PipelineRun;
use App\Services\Ai\AiTool;

class GetPipelineRunsTool implements AiTool
{
    public function name(): string
    {
        return 'get_pipeline_runs';
    }

    public function description(): string
    {
        return 'List recent pipeline runs with status, rows processed/failed, duration and errors.';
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
                    'description' => 'Maximum number of runs to return (default 25, max 50).',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): array
    {
        $organizationId = Organization::currentId();

        if ($organizationId === null) {
            return ['runs' => []];
        }

        $limit = max(1, min(50, (int) ($arguments['limit'] ?? 25)));

        $runs = PipelineRun::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('started_at')
            ->limit($limit)
            ->get(['id', 'pipeline_id', 'status', 'rows_processed', 'rows_failed', 'duration_ms', 'started_at', 'finished_at', 'error'])
            ->toArray();

        return ['runs' => $runs];
    }
}
