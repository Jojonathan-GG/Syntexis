<?php

namespace App\Services\Directives;

use App\Models\DataRecord;
use App\Models\Dataset;
use App\Services\A2ui\Data\Numbers;
use App\Services\Dashboard\ColumnProfiler;

/**
 * Reads a dataset's columns as business roles: which one is revenue, which
 * ones are segments, and which is the clock. Roles are inferred from values
 * first, because ingested CSV columns arrive typed as strings.
 */
final class ColumnRoles
{
    /**
     * @var array<string, array<int, string>> role => keywords, most specific first
     */
    private const MEASURE_KEYWORDS = [
        'revenue' => ['revenue', 'gmv', 'sales', 'amount', 'total', 'price'],
        'profit' => ['profit', 'margin'],
        'cost' => ['cogs', 'cost'],
        'discount' => ['discount', 'promo'],
        'quantity' => ['units', 'quantity', 'qty', 'volume'],
    ];

    /**
     * @var array<int, string> dimension names worth grouping by, most useful first
     */
    private const DIMENSION_KEYWORDS = [
        'product', 'sku', 'item', 'region', 'country', 'market', 'channel',
        'category', 'segment', 'department', 'plan', 'tier', 'customer', 'industry',
    ];

    private const ID_PATTERN = '/(^id$|_id$|uuid|guid)/';

    private const SAMPLE_LIMIT = 500;

    public function __construct(private readonly ColumnProfiler $profiler = new ColumnProfiler) {}

    /**
     * @return array{revenue: ?string, profit: ?string, cost: ?string, discount: ?string, quantity: ?string, time: ?string, status: ?string, dimensions: array<int, string>}
     */
    public function detect(Dataset $dataset): array
    {
        $profile = $this->profiler->profile($dataset, self::SAMPLE_LIMIT);
        $sample = $this->sampleRows($dataset);
        $numeric = $this->numericColumns($sample);

        $time = $this->timeColumn($profile);
        $status = $this->statusColumn($profile, $numeric, $time);
        $measures = $this->measures($numeric, $time, $status);

        return [
            'revenue' => $measures['revenue'],
            'profit' => $measures['profit'],
            'cost' => $measures['cost'],
            'discount' => $measures['discount'],
            'quantity' => $measures['quantity'],
            'time' => $time,
            'status' => $status,
            'dimensions' => $this->dimensions($profile, $numeric, $time, $status, count($sample)),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sampleRows(Dataset $dataset): array
    {
        return DataRecord::withoutGlobalScopes()
            ->where('dataset_id', $dataset->id)
            ->latest('id')
            ->limit(self::SAMPLE_LIMIT)
            ->get(['data'])
            ->map(fn (DataRecord $record): array => is_array($record->data) ? $record->data : [])
            ->all();
    }

    /**
     * A column is numeric when at least 80% of its non-empty values are.
     *
     * @param  array<int, array<string, mixed>>  $sample
     * @return array<string, float> column => sum of its numeric values
     */
    private function numericColumns(array $sample): array
    {
        $values = [];

        foreach ($sample as $row) {
            foreach ($row as $name => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $values[(string) $name][] = $value;
            }
        }

        $numeric = [];

        foreach ($values as $name => $columnValues) {
            $numbers = array_filter(
                array_map(fn (mixed $value): int|float|null => Numbers::toFloatOrNull($value), $columnValues),
                fn (int|float|null $value): bool => $value !== null,
            );

            if ($numbers !== [] && count($numbers) / count($columnValues) >= 0.8) {
                $numeric[$name] = (float) array_sum($numbers);
            }
        }

        return $numeric;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     */
    private function timeColumn(array $profile): ?string
    {
        foreach ($profile as $name => $column) {
            if (($column['timestamp_like'] ?? false) === true) {
                return (string) $name;
            }
        }

        return null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @param  array<string, float>  $numeric
     */
    private function statusColumn(array $profile, array $numeric, ?string $time): ?string
    {
        $negative = array_map('strtolower', (array) config('directives.negative_statuses', []));

        foreach ($profile as $name => $column) {
            $name = (string) $name;
            $cardinality = (int) ($column['cardinality'] ?? 0);

            if ($name === $time || isset($numeric[$name]) || preg_match(self::ID_PATTERN, strtolower($name)) === 1) {
                continue;
            }

            if ($cardinality < 2 || $cardinality > 8) {
                continue;
            }

            $distinct = array_map(fn (mixed $value): string => strtolower((string) $value), (array) ($column['distinct'] ?? []));

            if (array_intersect($distinct, $negative) !== []) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @param  array<string, float>  $numeric
     * @return array{revenue: ?string, profit: ?string, cost: ?string, discount: ?string, quantity: ?string}
     */
    private function measures(array $numeric, ?string $time, ?string $status): array
    {
        $candidates = array_values(array_diff(array_keys($numeric), array_filter([$time, $status])));
        $roles = array_fill_keys(array_keys(self::MEASURE_KEYWORDS), null);
        $used = [];

        foreach (self::MEASURE_KEYWORDS as $role => $keywords) {
            foreach ($keywords as $keyword) {
                $match = null;

                foreach ($candidates as $candidate) {
                    if (! isset($used[$candidate]) && str_contains(strtolower($candidate), $keyword)) {
                        $match = $candidate;

                        break;
                    }
                }

                if ($match !== null) {
                    $roles[$role] = $match;
                    $used[$match] = true;

                    break;
                }
            }
        }

        if ($roles['revenue'] === null) {
            $remaining = array_values(array_diff($candidates, array_keys($used)));

            if ($remaining !== []) {
                usort($remaining, fn (string $first, string $second): int => abs($numeric[$second]) <=> abs($numeric[$first]));
                $roles['revenue'] = $remaining[0];
            }
        }

        return $roles;
    }

    /**
     * @param  array<string, array<string, mixed>>  $profile
     * @param  array<string, float>  $numeric
     * @return array<int, string>
     */
    private function dimensions(array $profile, array $numeric, ?string $time, ?string $status, int $rowCount): array
    {
        $ranked = [];

        foreach ($profile as $name => $column) {
            $name = (string) $name;
            $cardinality = (int) ($column['cardinality'] ?? 0);

            if ($name === $time || $name === $status || isset($numeric[$name])) {
                continue;
            }

            if (preg_match(self::ID_PATTERN, strtolower($name)) === 1) {
                continue;
            }

            if ($cardinality < 2 || $cardinality > 25) {
                continue;
            }

            // Guard against identifier-like columns, but never on tiny samples
            // where two distinct values already look unique.
            if ($rowCount >= 20 && $cardinality / $rowCount >= 0.8) {
                continue;
            }

            $ranked[] = [
                'name' => $name,
                'keyword' => $this->keywordRank($name),
                'bucketed' => $cardinality <= 12 ? 0 : 1,
                'null_rate' => (float) ($column['null_rate'] ?? 0.0),
            ];
        }

        usort($ranked, fn (array $first, array $second): int => [$first['keyword'], $first['bucketed'], $first['null_rate'], $first['name']]
            <=> [$second['keyword'], $second['bucketed'], $second['null_rate'], $second['name']]);

        $limit = max(0, (int) config('directives.dimension_limit', 2));

        return array_slice(array_column($ranked, 'name'), 0, $limit);
    }

    private function keywordRank(string $name): int
    {
        foreach (self::DIMENSION_KEYWORDS as $index => $keyword) {
            if (str_contains(strtolower($name), $keyword)) {
                return $index;
            }
        }

        return count(self::DIMENSION_KEYWORDS);
    }
}
