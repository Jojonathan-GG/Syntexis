<?php

namespace App\Services\A2ui\Data\Queries;

use App\Services\A2ui\Data\Query;
use App\Services\A2ui\Data\RecordAggregator;

/**
 * Record counts per distinct value of one column, highest first.
 */
final class BreakdownQuery implements Query
{
    use RecordAggregator;

    public function name(): string
    {
        return 'breakdown';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $groups = [];

        foreach ($this->recordsFor($datasetId) as $row) {
            $label = (string) ($row[$params['field'] ?? ''] ?? '');
            $groups[$label] = ($groups[$label] ?? 0) + 1;
        }

        arsort($groups);
        $segments = [];

        foreach ($groups as $label => $value) {
            $segments[] = ['label' => $label, 'value' => $value];
        }

        return ['segments' => $segments];
    }
}
