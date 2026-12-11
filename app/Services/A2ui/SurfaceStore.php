<?php

namespace App\Services\A2ui;

use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\Dataset;
use App\Services\A2ui\Data\QueryRegistry;
use App\Services\A2ui\Data\QuerySpec;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Assembles a surface from a persisted tree at read time.
 *
 * Resolved values stay in dashboard_snapshots, so `dashboards.layout` holds
 * only the tree and its bindings. Every distinct query is loaded once.
 */
final class SurfaceStore
{
    public function __construct(private readonly int $organizationId) {}

    public function assemble(Dashboard $dashboard): ?Surface
    {
        $layout = is_array($dashboard->layout) ? $dashboard->layout : [];
        $tree = is_array($layout['tree'] ?? null) ? $layout['tree'] : null;

        if ($tree === null) {
            return null;
        }

        $tree = $this->degradeMissingDatasets($tree);
        $tree = $this->degradeUnknownComponents($tree);
        $tree = $this->trimToBudgets($dashboard, $tree);

        [$bindings, $specs] = $this->collectBindings($tree);
        $snapshots = $this->loadSnapshots($dashboard, $specs);

        $data = [];

        foreach ($bindings as $nodeId => $key) {
            $data[$nodeId] = $snapshots[$key] ?? null;
        }

        return new Surface(
            'dashboard:'.$dashboard->id,
            $tree,
            $data,
            $bindings,
            is_int($layout['catalog_version'] ?? null) ? $layout['catalog_version'] : Catalog::VERSION,
        );
    }

    /**
     * Replace any node whose bound dataset no longer exists, keeping siblings.
     *
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    private function degradeMissingDatasets(array $tree): array
    {
        $datasetIds = $this->boundDatasetIds($tree);

        if ($datasetIds === []) {
            return $tree;
        }

        $existing = Dataset::withoutGlobalScopes()
            ->where('organization_id', $this->organizationId)
            ->whereIn('id', $datasetIds)
            ->pluck('id')
            ->all();

        $missing = array_values(array_diff($datasetIds, $existing));

        return $this->degrade($tree, $missing);
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<int, int>  $missing
     * @return array<string, mixed>
     */
    private function degrade(array $tree, array $missing): array
    {
        $datasetId = $tree['binding']['dataset_id'] ?? null;

        if (is_int($datasetId) && in_array($datasetId, $missing, true)) {
            return [
                'id' => $tree['id'],
                'component' => 'unavailable',
                'props' => ['reason' => 'dataset_missing'],
                'binding' => null,
                'children' => [],
                'meta' => $tree['meta'],
            ];
        }

        $children = [];

        foreach ($tree['children'] ?? [] as $child) {
            $children[] = is_array($child) ? $this->degrade($child, $missing) : $child;
        }

        $tree['children'] = $children;

        return $tree;
    }

    /**
     * Replace a node whose component is no longer in the catalog, so a stale
     * tree shows an honest "unavailable" card instead of nothing.
     *
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    private function degradeUnknownComponents(array $tree): array
    {
        $component = $tree['component'] ?? null;

        if (! is_string($component) || ! Catalog::has($component)) {
            return [
                'id' => is_string($tree['id'] ?? null) ? $tree['id'] : 'unknown',
                'component' => 'unavailable',
                'props' => ['reason' => 'component_retired'],
                'binding' => null,
                'children' => [],
                'meta' => [
                    'title' => is_string($tree['meta']['title'] ?? null) ? $tree['meta']['title'] : '',
                    'hidden' => (bool) ($tree['meta']['hidden'] ?? false),
                    'origin' => 'system',
                    'section' => is_string($tree['meta']['section'] ?? null) ? $tree['meta']['section'] : 'overview',
                ],
            ];
        }

        $children = [];

        foreach ($tree['children'] ?? [] as $child) {
            $children[] = is_array($child) ? $this->degradeUnknownComponents($child) : $child;
        }

        $tree['children'] = $children;

        return $tree;
    }

    /**
     * Enforce the catalog budgets at read time: a stored tree that exceeds the
     * node, depth or binding budgets is trimmed before its queries are run.
     *
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    private function trimToBudgets(Dashboard $dashboard, array $tree): array
    {
        $validation = (new Validator)->validate($tree);

        if ($validation->isValid()) {
            return $tree;
        }

        Log::warning('Surface validation trimmed a stored tree.', [
            'dashboard_id' => $dashboard->id,
            'errors' => $validation->errors(),
        ]);

        return $validation->tree() ?? $tree;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<int, int>
     */
    private function boundDatasetIds(array $tree): array
    {
        $ids = [];
        $datasetId = $tree['binding']['dataset_id'] ?? null;

        if (is_int($datasetId)) {
            $ids[] = $datasetId;
        }

        foreach ($tree['children'] ?? [] as $child) {
            if (is_array($child)) {
                $ids = [...$ids, ...$this->boundDatasetIds($child)];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array{0: array<string, string>, 1: array<string, QuerySpec>}
     */
    private function collectBindings(array $tree): array
    {
        $bindings = [];
        $specs = [];

        $walk = function (array $node) use (&$walk, &$bindings, &$specs): void {
            $spec = is_array($node['binding'] ?? null) ? QuerySpec::fromArray($node['binding']) : null;

            if ($spec !== null) {
                $bindings[(string) $node['id']] = $spec->key();
                $specs[$spec->key()] = $spec;
            }

            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };

        $walk($tree);

        return [$bindings, $specs];
    }

    /**
     * Load every bound snapshot in one query and compute the missing ones.
     *
     * @param  array<string, QuerySpec>  $specs
     * @return array<string, array<string, mixed>|null>
     */
    private function loadSnapshots(Dashboard $dashboard, array $specs): array
    {
        if ($specs === []) {
            return [];
        }

        $keys = array_keys($specs);

        /** @var Collection<string, DashboardSnapshot> $existing */
        $existing = DashboardSnapshot::withoutGlobalScopes()
            ->where('dashboard_id', $dashboard->id)
            ->whereIn('key', $keys)
            ->get()
            ->keyBy('key');

        $payloads = [];

        foreach ($specs as $key => $spec) {
            $snapshot = $existing->get($key);

            if ($snapshot !== null) {
                $payloads[$key] = $snapshot->data;

                continue;
            }

            $result = (new QueryRegistry($this->organizationId))->run($spec);

            if ($result === null) {
                $payloads[$key] = null;

                continue;
            }

            DashboardSnapshot::updateOrCreate(
                ['dashboard_id' => $dashboard->id, 'key' => $key],
                [
                    'organization_id' => $dashboard->organization_id,
                    'dataset_id' => $spec->datasetId,
                    'data' => $result->payload,
                    'computed_at' => now(),
                ],
            );

            $payloads[$key] = $result->payload;
        }

        return $payloads;
    }
}
