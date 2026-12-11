<?php

namespace App\Services\A2ui\Data;

/**
 * The parameters every query reads, declared in one place.
 *
 * The curator model invents its own names for a bound column ("field" and
 * "value" are the common pair), so each declaration here also lists the
 * aliases that mean the same parameter. Bindings are normalized against this
 * contract in QuerySpec, and the declared names are shown to the model through
 * Catalog::forClient(), so a well-formed binding and a guessed one both run.
 */
final class QueryContract
{
    /**
     * @var array<int, string>
     */
    public const AGGREGATIONS = ['count', 'sum', 'avg', 'min', 'max'];

    /**
     * @var array<string, array<string, array{type: string, values?: array<int, string>, required?: bool, aliases?: array<int, string>}>>
     */
    private const PARAMS = [
        'stat_aggregate' => [
            'field' => ['type' => 'string', 'required' => true, 'aliases' => ['value', 'value_field', 'column']],
            'agg' => ['type' => 'enum', 'values' => self::AGGREGATIONS],
        ],
        'time_series' => [
            'x' => ['type' => 'string', 'required' => true, 'aliases' => ['field', 'date_field', 'x_field', 'group_by']],
            'y' => ['type' => 'string', 'required' => true, 'aliases' => ['value', 'value_field', 'y_field', 'metric']],
            'agg' => ['type' => 'enum', 'values' => self::AGGREGATIONS],
        ],
        'top_n' => [
            'group_by' => ['type' => 'string', 'required' => true, 'aliases' => ['field', 'group', 'category', 'label_field']],
            'field' => ['type' => 'string', 'aliases' => ['value', 'value_field', 'metric']],
            'agg' => ['type' => 'enum', 'values' => self::AGGREGATIONS],
            'n' => ['type' => 'integer', 'aliases' => ['limit']],
        ],
        'breakdown' => [
            'field' => ['type' => 'string', 'required' => true, 'aliases' => ['group_by', 'group', 'category']],
            'value' => ['type' => 'string', 'aliases' => ['value_field', 'metric']],
            'agg' => ['type' => 'enum', 'values' => self::AGGREGATIONS],
        ],
        'anomaly_flag' => [
            'metric' => ['type' => 'string', 'required' => true, 'aliases' => ['field', 'value', 'value_field']],
        ],
        'freshness' => [],
        'pipeline_stats' => [],
        'run_volume' => [],
        'alerts_feed' => [],
        'activity_feed' => [],
        'top_datasets' => [],
    ];

    /**
     * Rewrite the aliases a model or an older widget used into the parameter
     * name the query reads. Each original key feeds at most one parameter, so
     * a top_n binding that calls its grouping column "field" yields both a
     * group_by and a measure instead of overwriting one with the other.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function normalize(string $queryName, array $params): array
    {
        $declared = self::PARAMS[$queryName] ?? null;

        if ($declared === null || $params === []) {
            return $params;
        }

        $normalized = $params;
        $claimed = [];

        foreach ($declared as $name => $definition) {
            $source = null;

            foreach ([$name, ...($definition['aliases'] ?? [])] as $candidate) {
                if (array_key_exists($candidate, $params) && ! isset($claimed[$candidate])) {
                    $source = $candidate;

                    break;
                }
            }

            if ($source === null) {
                continue;
            }

            $claimed[$source] = true;
            $normalized[$name] = $params[$source];
        }

        return $normalized;
    }

    /**
     * The declarations as the curator sees them: canonical names only, since
     * aliases exist to forgive a model that ignores them.
     *
     * @return array<string, array<string, array{type: string, values?: array<int, string>, required?: bool}>>
     */
    public static function forClient(): array
    {
        $declarations = [];

        foreach (self::PARAMS as $queryName => $params) {
            $declarations[$queryName] = array_map(
                fn (array $definition): array => array_filter(
                    $definition,
                    fn (string $key): bool => $key !== 'aliases',
                    ARRAY_FILTER_USE_KEY,
                ),
                $params,
            );
        }

        return $declarations;
    }
}
