<?php

namespace App\Http\Controllers;

use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\Dataset;
use App\Services\Dashboard\SnapshotBuilder;
use App\Services\Directives\DirectiveRepository;
use Inertia\Inertia;
use Inertia\Response;

class DatasetController extends Controller
{
    public function index(): Response
    {
        $datasets = Dataset::with('connection')
            ->withCount('records')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Datasets/Index', [
            'datasets' => $datasets,
        ]);
    }

    public function show(Dataset $dataset): Response
    {
        $dashboard = Dashboard::forDataset((int) $dataset->organization_id, (int) $dataset->id);
        $widgets = $dashboard?->widgets() ?? [];
        $visibleWidgets = array_values(array_filter(
            $widgets,
            fn (array $widget): bool => ($widget['hidden'] ?? false) !== true,
        ));

        if ($dashboard !== null && $visibleWidgets !== []) {
            $snapshotBuilder = new SnapshotBuilder;

            foreach ($visibleWidgets as $widget) {
                $key = SnapshotBuilder::keyFor($widget);

                if (! DashboardSnapshot::where('dashboard_id', $dashboard->id)->where('key', $key)->exists()) {
                    $snapshotBuilder->buildWidget($dashboard, $widget);
                }
            }

            $keys = array_map(fn (array $widget): string => SnapshotBuilder::keyFor($widget), $visibleWidgets);
            $snapshots = DashboardSnapshot::where('dashboard_id', $dashboard->id)
                ->whereIn('key', $keys)
                ->get()
                ->keyBy('key');

            foreach ($visibleWidgets as &$widget) {
                $widget['data'] = $snapshots->get(SnapshotBuilder::keyFor($widget))?->data;
            }
            unset($widget);
        }

        return Inertia::render('Datasets/Show', [
            'dataset' => $dataset->load('connection'),
            'records' => $dataset->records()->latest()->limit(25)->get(),
            'directives' => (new DirectiveRepository)->forDataset((int) $dataset->id),
            'pipelines' => $dataset->pipelines()->with('latestRun')->latest()->limit(10)->get(),
            'dashboard' => $dashboard === null ? null : [
                'id' => $dashboard->id,
                'status' => $dashboard->status,
                'version' => $dashboard->version,
                'widgets' => $visibleWidgets,
            ],
        ]);
    }
}
