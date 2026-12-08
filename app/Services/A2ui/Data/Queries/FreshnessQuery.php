<?php

namespace App\Services\A2ui\Data\Queries;

use App\Models\Dataset;
use App\Services\A2ui\Data\Query;

/**
 * How recently a dataset was refreshed, and how many records it holds.
 */
final class FreshnessQuery implements Query
{
    public function name(): string
    {
        return 'freshness';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $dataset = $datasetId === null
            ? null
            : Dataset::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->find($datasetId);

        return [
            'freshness_at' => $dataset?->freshness_at?->toIso8601String(),
            'record_count' => (int) ($dataset?->record_count ?? 0),
        ];
    }
}
