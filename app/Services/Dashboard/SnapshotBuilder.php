<?php

namespace App\Services\Dashboard;

use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Services\A2ui\Data\QueryRegistry;
use App\Services\A2ui\Data\QuerySpec;

/**
 * Materializes the data a dashboard widget needs, keyed so several widgets
 * over the same computation share one row.
 */
final class SnapshotBuilder
{
    /**
     * @var array<string, string> legacy dashboard template => query name
     */
    private const TEMPLATE_QUERIES = [
        'stat_card' => 'stat_aggregate',
        'line_chart' => 'time_series',
        'bar_chart' => 'time_series',
        'top_n_table' => 'top_n',
        'category_breakdown' => 'breakdown',
        'freshness_indicator' => 'freshness',
        'pipeline_stats' => 'pipeline_stats',
        'run_volume_chart' => 'run_volume',
        'alerts_feed' => 'alerts_feed',
        'activity_feed' => 'activity_feed',
        'top_datasets' => 'top_datasets',
        'anomaly_flag' => 'anomaly_flag',
    ];

    public function buildForDashboard(Dashboard $dashboard): void
    {
        foreach ($dashboard->widgets() as $widget) {
            if (($widget['hidden'] ?? false) === true) {
                continue;
            }

            $this->buildWidget($dashboard, $widget);
        }
    }

    /** @param array<string, mixed> $widget */
    public function buildWidget(Dashboard $dashboard, array $widget): void
    {
        $spec = self::specForWidget($widget);

        if ($spec === null) {
            return;
        }

        $result = (new QueryRegistry($dashboard->organization_id))->run($spec);

        if ($result === null) {
            return;
        }

        DashboardSnapshot::updateOrCreate(
            ['dashboard_id' => $dashboard->id, 'key' => self::keyFor($widget)],
            [
                'organization_id' => $dashboard->organization_id,
                'dataset_id' => $widget['dataset_id'] ?? null,
                'data' => $result->payload,
                'computed_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $widget
     */
    public static function specForWidget(array $widget): ?QuerySpec
    {
        $template = $widget['template'] ?? null;

        if (! is_string($template) || ! isset(self::TEMPLATE_QUERIES[$template])) {
            return null;
        }

        $params = $widget['params'] ?? [];
        $datasetId = $widget['dataset_id'] ?? null;

        return new QuerySpec(
            self::TEMPLATE_QUERIES[$template],
            is_int($datasetId) ? $datasetId : null,
            is_array($params) ? $params : [],
        );
    }

    /** @param array<string, mixed> $widget */
    public static function keyFor(array $widget): string
    {
        return $widget['template'].':'.($widget['dataset_id'] ?? 0).':'.sha1(json_encode($widget['params'] ?? [], JSON_THROW_ON_ERROR));
    }
}
