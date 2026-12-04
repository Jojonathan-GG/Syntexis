<?php

namespace App\Services\Dashboard;

use App\Models\DataRecord;
use App\Models\Dataset;

final class ColumnProfiler
{
    private const TIMESTAMP_PATTERN = '/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2})?/';

    /**
     * Profile each schema column of a dataset over a bounded record sample.
     *
     * @return array<string, array{type: string, cardinality: int, null_rate: float, min: mixed, max: mixed, timestamp_like: bool, distinct: array<int, string>}>
     */
    public function profile(Dataset $dataset, int $sampleSize = 500): array
    {
        $schema = is_array($dataset->schema_json) ? $dataset->schema_json : [];

        $columns = [];

        foreach ($schema as $column) {
            if (is_array($column) && isset($column['name'])) {
                $columns[(string) $column['name']] = [
                    'type' => is_string($column['type'] ?? null) ? $column['type'] : 'string',
                    'values' => [],
                ];
            }
        }

        $records = DataRecord::withoutGlobalScopes()
            ->where('dataset_id', $dataset->id)
            ->latest('id')
            ->limit($sampleSize)
            ->get(['data']);

        foreach ($records as $record) {
            $data = is_array($record->data) ? $record->data : [];

            foreach ($data as $name => $value) {
                $name = (string) $name;

                if (! isset($columns[$name])) {
                    $columns[$name] = [
                        'type' => $this->typeOf($value),
                        'values' => [],
                    ];
                }

                $columns[$name]['values'][] = $value;
            }
        }

        $profiled = [];

        foreach ($columns as $name => $column) {
            $profiled[$name] = $this->profileColumn($column['type'], $column['values']);
        }

        return $profiled;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array{type: string, cardinality: int, null_rate: float, min: mixed, max: mixed, timestamp_like: bool, distinct: array<int, string>}
     */
    private function profileColumn(string $type, array $values): array
    {
        $rowCount = max(count($values), 1);
        $nonNull = array_values(array_filter($values, fn ($value): bool => $value !== null));
        $nullRate = round((count($values) - count($nonNull)) / $rowCount, 4);

        $distinctValues = [];
        $stringValues = [];

        foreach ($nonNull as $value) {
            if (is_string($value)) {
                $stringValues[] = $value;
                $distinctValues[$value] = true;
            } elseif (is_bool($value)) {
                $distinctValues[$value ? 'true' : 'false'] = true;
            } else {
                $distinctValues[(string) $value] = true;
            }
        }

        $distinct = array_slice(array_keys($distinctValues), 0, 25);

        return [
            'type' => $type,
            'cardinality' => count($distinctValues),
            'null_rate' => $nullRate,
            'min' => $nonNull === [] ? null : min($nonNull),
            'max' => $nonNull === [] ? null : max($nonNull),
            'timestamp_like' => $type === 'string' && $this->isTimestampLike($stringValues, count($nonNull)),
            'distinct' => $distinct,
        ];
    }

    /**
     * @param  array<int, string>  $stringValues
     */
    private function isTimestampLike(array $stringValues, int $nonNullCount): bool
    {
        if ($stringValues === [] || $nonNullCount === 0) {
            return false;
        }

        $matches = 0;

        foreach ($stringValues as $value) {
            $containsDigit = preg_match('/\d/', $value) === 1;

            if ($containsDigit && (preg_match(self::TIMESTAMP_PATTERN, $value) === 1 || strtotime($value) !== false)) {
                $matches++;
            }
        }

        return $matches / $nonNullCount >= 0.8;
    }

    private function typeOf(mixed $value): string
    {
        return match (true) {
            is_int($value), is_float($value) => 'number',
            is_bool($value) => 'boolean',
            is_array($value) => 'json',
            default => 'string',
        };
    }
}
