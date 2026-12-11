<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\A2ui\SurfaceStore;
use App\Services\A2ui\Translation\WidgetTranslator;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SurfaceStoreTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Dataset $dataset;

    private Dashboard $dashboard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->dataset = Dataset::factory()->create([
            'organization_id' => $this->organization->id,
            'record_count' => 1,
        ]);
        DataRecord::factory()->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            'data' => ['total' => 10],
        ]);

        $this->dashboard = $this->dashboardWithWidgets([
            $this->widget('stat_card', 'Revenue', ['agg' => 'sum', 'field' => 'total']),
            $this->widget('stat_card', 'Same totals', ['agg' => 'sum', 'field' => 'total']),
            $this->widget('category_breakdown', 'By status', ['field' => 'status', 'agg' => 'count']),
        ]);
    }

    public function test_assemble_returns_tree_data_and_bindings(): void
    {
        $surface = (new SurfaceStore($this->organization->id))->assemble($this->dashboard);

        $this->assertSame('dashboard:'.$this->dashboard->id, $surface->id);
        $this->assertSame('container', $surface->tree['component']);

        $firstNodeId = $surface->tree['children'][0]['children'][0]['id'];

        $this->assertArrayHasKey($firstNodeId, $surface->data);
        $this->assertStringStartsWith('stat_aggregate:', $surface->bindings[$firstNodeId]);
        $this->assertSame(10, (int) $surface->data[$firstNodeId]['value']);
    }

    public function test_assemble_resolves_each_distinct_query_once(): void
    {
        foreach ($this->dashboard->widgets() as $widget) {
            (new SnapshotBuilder)->buildWidget($this->dashboard, $widget);
        }

        $snapshotReads = 0;
        DB::listen(function ($query) use (&$snapshotReads): void {
            if (str_contains($query->sql, 'dashboard_snapshots')) {
                $snapshotReads++;
            }
        });

        (new SurfaceStore($this->organization->id))->assemble($this->dashboard);

        $this->assertSame(1, $snapshotReads);
    }

    public function test_assemble_returns_null_when_tree_is_null(): void
    {
        $dashboard = Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => [], 'tree' => null],
        ]);

        $this->assertNull((new SurfaceStore($this->organization->id))->assemble($dashboard));
    }

    public function test_node_bound_to_a_deleted_dataset_degrades_to_unavailable(): void
    {
        $firstNodeId = $this->dashboard->layout['tree']['children'][0]['children'][0]['id'];
        $secondNodeId = $this->dashboard->layout['tree']['children'][0]['children'][2]['id'];

        $this->dataset->delete();

        $surface = (new SurfaceStore($this->organization->id))->assemble($this->dashboard);

        $this->assertSame('unavailable', $this->nodeById($surface->tree, $firstNodeId)['component']);
        $this->assertSame('dataset_missing', $this->nodeById($surface->tree, $firstNodeId)['props']['reason']);
        $this->assertSame('unavailable', $this->nodeById($surface->tree, $secondNodeId)['component']);
    }

    public function test_a_node_without_a_binding_survives_a_missing_dataset(): void
    {
        $layout = $this->dashboard->layout;
        $layout['tree']['children'][0]['children'][] = [
            'id' => 'text_note',
            'component' => 'text',
            'props' => ['value' => 'Static note'],
            'binding' => null,
            'children' => [],
            'meta' => ['title' => 'Note', 'hidden' => false, 'origin' => 'user', 'section' => 'overview'],
        ];
        $this->dashboard->forceFill(['layout' => $layout])->save();

        $this->dataset->delete();

        $surface = (new SurfaceStore($this->organization->id))->assemble($this->dashboard->refresh());

        $this->assertSame('text', $this->nodeById($surface->tree, 'text_note')['component']);
    }

    public function test_a_chart_bound_with_curator_style_axis_names_renders_its_points(): void
    {
        DataRecord::factory()->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            'data' => ['total' => '25.50', 'date' => '2026-01-02'],
        ]);

        $dashboard = $this->dashboardWithWidgets([
            $this->widget('line_chart', 'Revenue over time', ['field' => 'date', 'value' => 'total', 'agg' => 'sum']),
        ]);

        $surface = (new SurfaceStore($this->organization->id))->assemble($dashboard);
        $chartNodeId = $surface->tree['children'][0]['children'][0]['id'];

        $this->assertNotEmpty($surface->data[$chartNodeId]['points']);
        $this->assertSame(25.5, (float) $surface->data[$chartNodeId]['points'][0]['value']);
    }

    public function test_missing_snapshot_is_computed_during_assembly(): void
    {
        DashboardSnapshot::query()->delete();

        $surface = (new SurfaceStore($this->organization->id))->assemble($this->dashboard);

        $firstNodeId = $surface->tree['children'][0]['children'][0]['id'];

        $this->assertSame(10, (int) $surface->data[$firstNodeId]['value']);
        $this->assertSame(2, DashboardSnapshot::count());
    }

    /**
     * @param  array<int, array<string, mixed>>  $widgets
     */
    private function dashboardWithWidgets(array $widgets): Dashboard
    {
        return Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => $widgets, 'tree' => WidgetTranslator::toTree($widgets)],
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function widget(string $template, string $title, array $params): array
    {
        return [
            'id' => 'w_'.substr(sha1($template.$title), 0, 13),
            'template' => $template,
            'title' => $title,
            'dataset_id' => $this->dataset->id,
            'params' => $params,
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>|null
     */
    private function nodeById(array $tree, string $id): ?array
    {
        if (($tree['id'] ?? null) === $id) {
            return $tree;
        }

        foreach ($tree['children'] ?? [] as $child) {
            $found = $this->nodeById($child, $id);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
