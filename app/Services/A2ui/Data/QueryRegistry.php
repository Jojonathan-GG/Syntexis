<?php

namespace App\Services\A2ui\Data;

use App\Services\A2ui\Data\Queries\ActivityFeedQuery;
use App\Services\A2ui\Data\Queries\AlertsFeedQuery;
use App\Services\A2ui\Data\Queries\AnomalyFlagQuery;
use App\Services\A2ui\Data\Queries\BreakdownQuery;
use App\Services\A2ui\Data\Queries\FreshnessQuery;
use App\Services\A2ui\Data\Queries\PipelineStatsQuery;
use App\Services\A2ui\Data\Queries\RunVolumeQuery;
use App\Services\A2ui\Data\Queries\StatAggregateQuery;
use App\Services\A2ui\Data\Queries\TimeSeriesQuery;
use App\Services\A2ui\Data\Queries\TopDatasetsQuery;
use App\Services\A2ui\Data\Queries\TopNQuery;

/**
 * Maps a query name to its implementation and runs it for one organization.
 */
final class QueryRegistry
{
    /**
     * @var array<string, class-string<Query>>
     */
    private const QUERIES = [
        'stat_aggregate' => StatAggregateQuery::class,
        'time_series' => TimeSeriesQuery::class,
        'top_n' => TopNQuery::class,
        'breakdown' => BreakdownQuery::class,
        'freshness' => FreshnessQuery::class,
        'pipeline_stats' => PipelineStatsQuery::class,
        'run_volume' => RunVolumeQuery::class,
        'alerts_feed' => AlertsFeedQuery::class,
        'activity_feed' => ActivityFeedQuery::class,
        'top_datasets' => TopDatasetsQuery::class,
        'anomaly_flag' => AnomalyFlagQuery::class,
    ];

    public function __construct(private readonly int $organizationId) {}

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_keys(self::QUERIES);
    }

    public function make(QuerySpec $spec): ?Query
    {
        $class = self::QUERIES[$spec->name] ?? null;

        return $class === null ? null : new $class;
    }

    /**
     * Run a spec, or return null when the query produced no payload.
     */
    public function run(QuerySpec $spec): ?QueryResult
    {
        $query = $this->make($spec);

        if ($query === null) {
            return null;
        }

        $payload = $query->execute($this->organizationId, $spec->datasetId, $spec->params);

        if ($payload === []) {
            return null;
        }

        return new QueryResult($spec->key(), $payload, now());
    }
}
