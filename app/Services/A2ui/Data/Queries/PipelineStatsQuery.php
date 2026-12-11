<?php

namespace App\Services\A2ui\Data\Queries;

use App\Models\Connection;
use App\Models\Dataset;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Services\A2ui\Data\Query;

/**
 * Workspace-wide ingestion health for the last thirty days.
 */
final class PipelineStatsQuery implements Query
{
    public function name(): string
    {
        return 'pipeline_stats';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $monthlyRuns = PipelineRun::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('created_at', '>=', now()->subDays(30))
            ->get(['status']);

        $successRate = $monthlyRuns->isNotEmpty()
            ? round($monthlyRuns->where('status', 'success')->count() / $monthlyRuns->count() * 100, 1)
            : 0.0;

        return [
            'connections' => Connection::withoutGlobalScopes()->where('organization_id', $organizationId)->count(),
            'activePipelines' => Pipeline::withoutGlobalScopes()->where('organization_id', $organizationId)->where('status', 'active')->count(),
            'records' => (int) Dataset::withoutGlobalScopes()->where('organization_id', $organizationId)->sum('record_count'),
            'successRate' => $successRate,
        ];
    }
}
