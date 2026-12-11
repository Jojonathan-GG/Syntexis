<?php

namespace App\Services\A2ui\Data\Queries;

use App\Models\Dataset;
use App\Services\A2ui\Data\Query;

/**
 * The organization's five largest datasets by record count.
 */
final class TopDatasetsQuery implements Query
{
    public function name(): string
    {
        return 'top_datasets';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $datasets = Dataset::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->orderByDesc('record_count')
            ->limit(5)
            ->get(['id', 'name', 'record_count'])
            ->toArray();

        return ['datasets' => $datasets];
    }
}
