<?php

namespace App\Services\A2ui\Data\Queries;

use App\Services\A2ui\Data\Query;
use App\Services\A2ui\Data\RecordAggregator;

/**
 * The highest-N groups of a column, ranked by the requested aggregation.
 */
final class TopNQuery implements Query
{
    use RecordAggregator;

    public function name(): string
    {
        return 'top_n';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $groups = [];
        $aggregation = (string) ($params['agg'] ?? 'count');

        foreach ($this->recordsFor($datasetId) as $row) {
            $label = (string) ($row[$params['group_by'] ?? ''] ?? '');
            $value = $aggregation === 'count' ? 1 : ($row[$params['field'] ?? ''] ?? null);

            if (is_numeric($value)) {
                $groups[$label][] = $aggregation === 'count' ? 1 : (float) $value;
            }
        }

        $rows = [];

        foreach ($groups as $label => $values) {
            $rows[] = ['label' => $label, 'value' => $this->aggregate($values, $aggregation) ?? 0];
        }

        usort($rows, fn (array $first, array $second): int => $second['value'] <=> $first['value']);

        return ['rows' => array_slice($rows, 0, (int) ($params['n'] ?? 10))];
    }
}
