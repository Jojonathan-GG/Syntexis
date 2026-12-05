<?php

namespace App\Services\Dashboard;

use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\Connection;
use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class SnapshotBuilder
{
    private const SAMPLE_LIMIT = 1000;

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
        $data = match ($widget['template']) {
            'stat_card' => $this->statCard($widget),
            'line_chart', 'bar_chart' => $this->timeSeries($widget),
            'top_n_table' => $this->topN($widget),
            'category_breakdown' => $this->breakdown($widget),
            'freshness_indicator' => $this->freshness($widget),
            'pipeline_stats' => $this->pipelineStats($dashboard),
            'run_volume_chart' => $this->runVolume(),
            'alerts_feed' => $this->alertsFeed(),
            'activity_feed' => $this->activityFeed(),
            'top_datasets' => $this->topDatasets(),
            'anomaly_flag' => $this->anomalyFlag($widget),
            default => null,
        };

        if ($data === null) {
            return;
        }

        DashboardSnapshot::updateOrCreate(
            ['dashboard_id' => $dashboard->id, 'key' => self::keyFor($widget)],
            [
                'organization_id' => $dashboard->organization_id,
                'dataset_id' => $widget['dataset_id'] ?? null,
                'data' => $data,
                'computed_at' => now(),
            ],
        );
    }

    /** @param array<string, mixed> $widget */
    public static function keyFor(array $widget): string
    {
        return $widget['template'].':'.($widget['dataset_id'] ?? 0).':'.sha1(json_encode($widget['params'] ?? [], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $widget
     * @return array{value: int|float|null, series: array<int, int|float>}
     */
    private function statCard(array $widget): array
    {
        $rows = $this->recordsFor($widget);
        $field = $widget['params']['field'] ?? null;
        $values = $field === null ? [] : $this->numericValues($rows, $field);

        return [
            'value' => $this->aggregate($values, $widget['params']['agg']),
            'series' => array_slice($values, -12),
        ];
    }

    /** @param array<string, mixed> $widget
     * @return array{points: array<int, array{label: string, value: int|float}>}
     */
    private function timeSeries(array $widget): array
    {
        $groups = [];

        foreach ($this->recordsFor($widget) as $row) {
            $timestamp = $row[$widget['params']['x']] ?? null;
            $date = is_string($timestamp) ? strtotime($timestamp) : false;

            if ($date !== false) {
                $groups[date('Y-m-d', $date)][] = $row[$widget['params']['y']] ?? null;
            }
        }

        ksort($groups);
        $points = [];

        foreach ($groups as $date => $values) {
            $numericValues = array_values(array_filter($values, fn ($value): bool => is_int($value) || is_float($value)));
            $points[] = [
                'label' => Carbon::parse($date)->format('M d'),
                'value' => $this->aggregate($numericValues, $widget['params']['agg']) ?? 0,
            ];
        }

        return ['points' => $points];
    }

    /** @param array<string, mixed> $widget
     * @return array{rows: array<int, array{label: string, value: int|float}>}
     */
    private function topN(array $widget): array
    {
        $groups = [];

        foreach ($this->recordsFor($widget) as $row) {
            $label = (string) ($row[$widget['params']['group_by']] ?? '');
            $value = $widget['params']['agg'] === 'count' ? 1 : ($row[$widget['params']['field'] ?? ''] ?? null);

            if (is_numeric($value)) {
                $groups[$label][] = $widget['params']['agg'] === 'count' ? 1 : (float) $value;
            }
        }

        $rows = [];

        foreach ($groups as $label => $values) {
            $rows[] = ['label' => $label, 'value' => $this->aggregate($values, $widget['params']['agg']) ?? 0];
        }

        usort($rows, fn (array $first, array $second): int => $second['value'] <=> $first['value']);

        return ['rows' => array_slice($rows, 0, (int) $widget['params']['n'])];
    }

    /** @param array<string, mixed> $widget
     * @return array{segments: array<int, array{label: string, value: int|float}>}
     */
    private function breakdown(array $widget): array
    {
        $groups = [];

        foreach ($this->recordsFor($widget) as $row) {
            $label = (string) ($row[$widget['params']['field']] ?? '');
            $groups[$label] = ($groups[$label] ?? 0) + 1;
        }

        arsort($groups);
        $segments = [];

        foreach ($groups as $label => $value) {
            $segments[] = ['label' => $label, 'value' => $value];
        }

        return ['segments' => $segments];
    }

    /** @param array<string, mixed> $widget
     * @return array{freshness_at: string|null, record_count: int}
     */
    private function freshness(array $widget): array
    {
        $dataset = Dataset::withoutGlobalScopes()->find($widget['dataset_id'] ?? null);

        return [
            'freshness_at' => $dataset?->freshness_at?->toIso8601String(),
            'record_count' => (int) ($dataset?->record_count ?? 0),
        ];
    }

    /** @return array{connections: int, activePipelines: int, records: int, successRate: float} */
    private function pipelineStats(Dashboard $dashboard): array
    {
        $monthlyRuns = PipelineRun::withoutGlobalScopes()
            ->where('organization_id', $dashboard->organization_id)
            ->where('created_at', '>=', now()->subDays(30))
            ->get(['status']);
        $successRate = $monthlyRuns->isNotEmpty()
            ? round($monthlyRuns->where('status', 'success')->count() / $monthlyRuns->count() * 100, 1)
            : 0.0;

        return [
            'connections' => Connection::withoutGlobalScopes()->where('organization_id', $dashboard->organization_id)->count(),
            'activePipelines' => Pipeline::withoutGlobalScopes()->where('organization_id', $dashboard->organization_id)->where('status', 'active')->count(),
            'records' => (int) Dataset::withoutGlobalScopes()->where('organization_id', $dashboard->organization_id)->sum('record_count'),
            'successRate' => $successRate,
        ];
    }

    /** @return array{points: array<int, array{label: string, value: int}>} */
    private function runVolume(): array
    {
        $runs = PipelineRun::whereNotNull('started_at')
            ->where('started_at', '>=', now()->subDays(13))
            ->get(['started_at']);
        $points = collect(range(0, 13))
            ->map(fn (int $offset): Carbon => now()->subDays(13 - $offset)->startOfDay())
            ->map(fn (Carbon $day): array => [
                'label' => $day->format('M d'),
                'value' => $runs->filter(fn (PipelineRun $run): bool => $run->started_at?->toDateString() === $day->toDateString())->count(),
            ])->all();

        return ['points' => $points];
    }

    /** @return array{alerts: array<int, array<string, mixed>>} */
    private function alertsFeed(): array
    {
        return ['alerts' => Alert::latest()->limit(5)->get(['id', 'title', 'severity', 'source', 'created_at'])->toArray()];
    }

    /** @return array{activity: array<int, array<string, mixed>>} */
    private function activityFeed(): array
    {
        $logs = AuditLog::with('user:id,name')->latest('created_at')->limit(5)->get();

        return ['activity' => $logs->map(fn (AuditLog $log): array => [
            'id' => $log->id,
            'description' => $log->description,
            'user' => $log->user?->name,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->all()];
    }

    /** @return array{datasets: array<int, array{id: int, name: string, record_count: int}>} */
    private function topDatasets(): array
    {
        return ['datasets' => Dataset::orderByDesc('record_count')->limit(5)->get(['id', 'name', 'record_count'])->toArray()];
    }

    /**
     * Detect a spike or dip of the metric's recent average against the sampled baseline.
     *
     * @param  array<string, mixed>  $widget
     * @return array{metric: string, value: float|int, baseline: float|int, deviation: float, direction: string|null, sample_size: int}|null
     */
    private function anomalyFlag(array $widget): ?array
    {
        $rows = $this->recordsFor($widget);
        $values = $this->numericValues($rows, (string) $widget['params']['metric']);

        if ($values === []) {
            return null;
        }

        $baseline = array_sum($values) / count($values);
        $recent = array_slice($values, 0, 10);
        $value = array_sum($recent) / count($recent);
        $deviation = $baseline == 0.0 ? 0.0 : ($value - $baseline) / $baseline;

        return [
            'metric' => (string) $widget['params']['metric'],
            'value' => $value,
            'baseline' => $baseline,
            'deviation' => $deviation,
            'direction' => $deviation > 0.25 ? 'spike' : ($deviation < -0.25 ? 'dip' : null),
            'sample_size' => count($values),
        ];
    }

    /** @param array<string, mixed> $widget
     * @return Collection<int, array<string, mixed>>
     */
    private function recordsFor(array $widget): Collection
    {
        return DataRecord::withoutGlobalScopes()
            ->where('dataset_id', $widget['dataset_id'])
            ->latest('id')
            ->limit(self::SAMPLE_LIMIT)
            ->get(['data'])
            ->map(fn (DataRecord $record): array => is_array($record->data) ? $record->data : collect($record->data)->all());
    }

    /** @return array<int, int|float> */
    private function numericValues(Collection $rows, string $field): array
    {
        return $rows->map(fn (array $row): mixed => $row[$field] ?? null)
            ->filter(fn (mixed $value): bool => is_int($value) || is_float($value))
            ->values()
            ->all();
    }

    /** @param array<int, int|float> $values */
    private function aggregate(array $values, string $aggregation): int|float|null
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
