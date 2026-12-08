<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\A2ui\NodeOperations;
use App\Services\A2ui\SurfaceStore;
use App\Services\A2ui\Translation\WidgetTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurfaceValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tree_over_the_binding_budget_is_trimmed_at_read_time(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        $children = [];

        for ($i = 0; $i < 14; $i++) {
            $children[] = [
                'id' => 'n'.$i,
                'component' => 'metric',
                'props' => ['label' => 'M'.$i],
                'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $dataset->id, 'params' => ['agg' => 'sum', 'field' => 'f'.$i]],
                'children' => [],
                'meta' => ['title' => 'M'.$i, 'hidden' => false, 'origin' => 'generated', 'section' => 'overview'],
            ];
        }

        $dashboard = Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'layout' => ['widgets' => [], 'tree' => [
                'id' => 'root', 'component' => 'container', 'props' => [], 'binding' => null,
                'children' => [$children[0] ? WidgetTranslator::sectionNode('overview', $children) : []],
                'meta' => ['title' => 'Dashboard', 'hidden' => false, 'origin' => 'system', 'section' => 'overview'],
            ]],
        ]);

        $surface = (new SurfaceStore($organization->id))->assemble($dashboard);

        $this->assertLessThanOrEqual(12, count($surface->bindings));
    }

    public function test_a_node_whose_component_left_the_catalog_degrades_to_unavailable(): void
    {
        $organization = Organization::factory()->create();
        $dashboard = Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'layout' => ['widgets' => [], 'tree' => [
                'id' => 'root', 'component' => 'container', 'props' => [], 'binding' => null,
                'children' => [[
                    'id' => 'n1', 'component' => 'retired_widget', 'props' => [], 'binding' => null,
                    'children' => [],
                    'meta' => ['title' => 'Gone', 'hidden' => false, 'origin' => 'generated', 'section' => 'overview'],
                ]],
                'meta' => ['title' => 'Dashboard', 'hidden' => false, 'origin' => 'system', 'section' => 'overview'],
            ]],
        ]);

        $surface = (new SurfaceStore($organization->id))->assemble($dashboard);

        $node = NodeOperations::find($surface->tree, 'n1');

        $this->assertSame('unavailable', $node['component']);
        $this->assertSame('component_retired', $node['props']['reason']);
    }
}
