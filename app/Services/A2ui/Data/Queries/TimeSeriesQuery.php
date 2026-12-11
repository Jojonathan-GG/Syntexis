<?php

namespace App\Services\A2ui\Data\Queries;

use App\Services\A2ui\Data\Query;
use App\Services\A2ui\Data\RecordAggregator;
use Carbon\Carbon;

/**
 * One aggregate value per calendar day, ordered oldest to newest.
 */
final class TimeSeriesQuery implements Query
{
    use RecordAggregator;

    public function name(): string
    {
        return 'time_series';
    }

    public function execute(int $organizationId, ?int $datasetId, array $params): array
    {
        $groups = [];

        foreach ($this->recordsFor($datasetId) as $row) {
            $timestamp = $row[$params['x'] ?? ''] ?? null;
            $date = is_string($timestamp) ? strtotime($timestamp) : false;

            if ($date !== false) {
                $groups[date('Y-m-d', $date)][] = $row[$params['y'] ?? ''] ?? null;
            }
        }

        ksort($groups);
        $points = [];

        foreach ($groups as $date => $values) {
            $numericValues = array_values(array_map(
                fn ($value): int|float|null => is_int($value) || is_float($value) ? $value : (is_string($value) && is_numeric(trim($value)) ? trim($value) + 0 : null),
                $values,
            ));
            $numericValues = array_values(array_filter($numericValues, fn ($value): bool => $value !== null));
            $points[] = [
                'label' => Carbon::parse($date)->format('M d'),
                'value' => $this->aggregate($numericValues, (string) ($params['agg'] ?? 'count')) ?? 0,
            ];
        }

        return ['points' => $points];
    }
}
