<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\Connection;
use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Metric;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Services\A2ui\SurfaceStore;
use App\Services\Ai\AiProviderResolver;
use App\Services\Dashboard\SnapshotBuilder;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $organizationId = auth()->user()->organization_id;
        $dashboard = Dashboard::centralFor($organizationId);
        $widgets = $dashboard?->widgets() ?? [];
        $visibleWidgets = array_values(array_filter(
            $widgets,
            fn (array $widget): bool => ($widget['hidden'] ?? false) !== true,
        ));

        if ($dashboard !== null && $visibleWidgets !== []) {
            $snapshotBuilder = new SnapshotBuilder;

            foreach ($visibleWidgets as $widget) {
                $key = SnapshotBuilder::keyFor($widget);
                $snapshotExists = DashboardSnapshot::where('dashboard_id', $dashboard->id)
                    ->where('key', $key)
                    ->exists();

                $datasetId = $widget['dataset_id'] ?? null;
                $datasetExists = $datasetId === null || Dataset::withoutGlobalScopes()->whereKey($datasetId)->exists();

                if (! $snapshotExists && $datasetExists) {
                    $snapshotBuilder->buildWidget($dashboard, $widget);
                }
            }

            $keys = array_map(fn (array $widget): string => SnapshotBuilder::keyFor($widget), $visibleWidgets);
            $snapshots = DashboardSnapshot::where('dashboard_id', $dashboard->id)
                ->whereIn('key', $keys)
                ->get()
                ->keyBy('key');
            $existingDatasetIds = Dataset::withoutGlobalScopes()
                ->whereIn('id', array_values(array_filter(array_column($visibleWidgets, 'dataset_id'))))
                ->pluck('id')
                ->all();

            foreach ($visibleWidgets as &$widget) {
                $datasetId = $widget['dataset_id'] ?? null;
                $widget['data'] = $datasetId !== null && ! in_array($datasetId, $existingDatasetIds, true)
                    ? null
                    : $snapshots->get(SnapshotBuilder::keyFor($widget))?->data;
            }
            unset($widget);
        }

        $runs = PipelineRun::whereNotNull('started_at')
            ->where('started_at', '>=', now()->subDays(13))
            ->get(['started_at', 'status']);
        $runVolume = collect(range(0, 13))
            ->map(fn (int $offset): Carbon => now()->subDays(13 - $offset)->startOfDay())
            ->map(fn (Carbon $day): array => [
                'date' => $day->toDateString(),
                'label' => $day->format('M d'),
                'count' => $runs->filter(fn (PipelineRun $run): bool => $run->started_at?->toDateString() === $day->toDateString())->count(),
                'success' => $runs->filter(fn (PipelineRun $run): bool => $run->started_at?->toDateString() === $day->toDateString() && $run->status === 'success')->count(),
                'failed' => $runs->filter(fn (PipelineRun $run): bool => $run->started_at?->toDateString() === $day->toDateString() && $run->status === 'failed')->count(),
            ]);
        $monthlyRuns = PipelineRun::where('created_at', '>=', now()->subDays(30))->get();
        $successRate = $monthlyRuns->isNotEmpty()
            ? round($monthlyRuns->where('status', 'success')->count() / $monthlyRuns->count() * 100, 1)
            : 0.0;

        $surface = $dashboard === null ? null : (new SurfaceStore($organizationId))->assemble($dashboard);

        $dashboardProps = $dashboard === null ? null : [
            'id' => $dashboard->id,
            'status' => $dashboard->status,
            'version' => $dashboard->version,
            'widgets' => $visibleWidgets,
            'surface' => $surface?->toArray(),
        ];

        return Inertia::render('Dashboard', [
            'dashboard' => $dashboardProps,
            'proposals' => $dashboard?->proposals()
                ->where('status', 'pending')
                ->orderBy('id')
                ->get(['id', 'kind', 'origin', 'payload', 'rationale']) ?? [],
            'datasets' => Dataset::query()->orderBy('name')->get(['id', 'name']),
            'aiConfigured' => (new AiProviderResolver)->resolve() !== null,
            // Kept temporarily until Task 12 replaces the legacy dashboard template.
            'stats' => [
                'connections' => Connection::count(),
                'activePipelines' => Pipeline::where('status', 'active')->count(),
                'records' => (int) Dataset::sum('record_count'),
                'liveRecords' => DataRecord::count(),
                'openAlerts' => Alert::where('status', 'open')->count(),
                'successRate' => $successRate,
                'runsToday' => PipelineRun::whereDate('created_at', today())->count(),
            ],
            'metrics' => Metric::orderBy('category')->orderBy('name')->get(),
            'runVolume' => $runVolume,
            'recentRuns' => PipelineRun::with('pipeline')->latest('started_at')->limit(6)->get(),
            'recentActivity' => AuditLog::with('user')->latest('created_at')->limit(8)->get(),
            'alerts' => Alert::latest()->limit(5)->get(),
            'topDatasets' => Dataset::orderByDesc('record_count')->limit(5)->get(),
        ]);
    }
}
