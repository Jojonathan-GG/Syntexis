<?php

namespace App\Services\A2ui\Data\Queries;

use App\Services\A2ui\Data\Query;
use App\Services\A2ui\Data\RecordAggregator;

/**
 * Compares the most recent values of a column against the whole sample.
 *
 * Returns an empty payload when no numeric values exist, which the registry
 * treats as "no snapshot to write".
 */
final class AnomalyFlagQuery implements Query
{
    use RecordAggregator;

    public function name(): string
    {
        return 'anomaly_flag';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $values = $this->numericValues($this->recordsFor($datasetId), (string) ($params['metric'] ?? ''));

        if ($values === []) {
            return [];
        }

        $baseline = array_sum($values) / count($values);
        $recent = array_slice($values, 0, 10);
        $value = array_sum($recent) / count($recent);
        $deviation = $baseline == 0.0 ? 0.0 : ($value - $baseline) / $baseline;

        return [
            'metric' => (string) ($params['metric'] ?? ''),
            'value' => $value,
            'baseline' => $baseline,
            'deviation' => $deviation,
            'direction' => $deviation > 0.25 ? 'spike' : ($deviation < -0.25 ? 'dip' : null),
            'sample_size' => count($values),
        ];
    }
}
