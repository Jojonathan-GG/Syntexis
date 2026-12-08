<?php

namespace App\Services\A2ui\Data\Queries;

use App\Services\A2ui\Data\Query;
use App\Services\A2ui\Data\RecordAggregator;

/**
 * A single aggregate over one numeric column.
 */
final class StatAggregateQuery implements Query
{
    use RecordAggregator;

    public function name(): string
    {
        return 'stat_aggregate';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $rows = $this->recordsFor($datasetId);
        $field = $params['field'] ?? null;
        $values = $field === null ? [] : $this->numericValues($rows, (string) $field);

        return [
            'value' => $this->aggregate($values, (string) ($params['agg'] ?? 'count')),
            'series' => array_slice($values, -12),
        ];
    }
}
