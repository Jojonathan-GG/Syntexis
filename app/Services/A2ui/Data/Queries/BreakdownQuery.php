<?php

namespace App\Services\A2ui\Data\Queries;

use App\Services\A2ui\Data\Numbers;
use App\Services\A2ui\Data\Query;
use App\Services\A2ui\Data\RecordAggregator;

/**
 * Record counts per distinct value of one column, highest first — or an
 * aggregate of a measure column per group when one is named.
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
        $field = $params['field'] ?? null;
        $measure = $params['value'] ?? null;
        $aggregation = (string) ($params['agg'] ?? 'count');
        $byMeasure = $aggregation !== 'count' && is_string($measure) && $measure !== '';

        $groups = [];

        foreach ($this->recordsFor($datasetId) as $row) {
            $label = (string) ($row[$field ?? ''] ?? '');

            if (! $byMeasure) {
                $groups[$label] = ($groups[$label] ?? 0) + 1;

                continue;
            }

            $number = Numbers::toFloatOrNull($row[$measure] ?? null);

            if ($number !== null) {
                $groups[$label][] = $number;
            } elseif (! isset($groups[$label])) {
                $groups[$label] = [];
            }
        }

        $totals = [];

        foreach ($groups as $label => $values) {
            $totals[$label] = $byMeasure ? ($this->aggregate($values, $aggregation) ?? 0) : $values;
        }

        arsort($totals);
        $segments = [];

        foreach ($totals as $label => $value) {
            $segments[] = ['label' => (string) $label, 'value' => $value];
        }

        return ['segments' => $segments];
    }
}
