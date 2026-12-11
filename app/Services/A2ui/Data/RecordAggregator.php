<?php

namespace App\Services\A2ui\Data;

use App\Models\DataRecord;
use Illuminate\Support\Collection;

/**
 * Shared sampling and aggregation for dashboard queries.
 *
 * Queries sample a fixed number of the most recent records and aggregate in
 * PHP. Pushing aggregation into SQL is a deliberate later optimization; the
 * shapes here must stay identical to the legacy dashboard payloads.
 */
trait RecordAggregator
{
    private const SAMPLE_LIMIT = 1000;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function recordsFor(?int $datasetId): Collection
    {
        if ($datasetId === null) {
            return collect();
        }

        return DataRecord::withoutGlobalScopes()
            ->where('dataset_id', $datasetId)
            ->latest('id')
            ->limit(self::SAMPLE_LIMIT)
            ->get(['data'])
            ->map(fn (DataRecord $record): array => is_array($record->data) ? $record->data : collect($record->data)->all());
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, int|float>
     */
    protected function numericValues(Collection $rows, string $field): array
    {
        return $rows->map(fn (array $row): mixed => $row[$field] ?? null)
            ->map(fn (mixed $value): mixed => self::numericOrNull($value))
            ->filter(fn (mixed $value): bool => $value !== null)
            ->values()
            ->all();
    }

    /**
     * Ingested data arrives typed loosely (CSV columns land as strings).
     * Accept numeric strings so aggregation is not silently empty.
     */
    private static function numericOrNull(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return trim($value) + 0;
        }

        return null;
    }

    /**
     * @param  array<int, int|float>  $values
     */
    protected function aggregate(array $values, string $aggregation): int|float|null
    {
        if ($aggregation === 'count') {
            return count($values);
        }

        if ($values === []) {
            return null;
        }

        return match ($aggregation) {
            'sum' => array_sum($values),
            'avg' => array_sum($values) / count($values),
            'min' => min($values),
            'max' => max($values),
            default => null,
        };
    }
}
