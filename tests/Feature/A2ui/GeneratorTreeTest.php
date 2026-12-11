<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\A2ui\Catalog;
use App\Services\A2ui\Validator;
use App\Services\Dashboard\DashboardGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneratorTreeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->actingAs(User::factory()->create(['organization_id' => $this->organization->id]));

        $dataset = Dataset::factory()->create([
            'organization_id' => $this->organization->id,
            'record_count' => 2,
        ]);
        $dataset->forceFill(['schema_json' => [
            ['name' => 'amount', 'type' => 'number'],
            ['name' => 'region', 'type' => 'string'],
            ['name' => 'created_at', 'type' => 'string'],
        ]])->save();

        foreach ([
            ['amount' => 100, 'region' => 'EMEA', 'created_at' => '2026-11-01T10:00:00Z'],
            ['amount' => 200, 'region' => 'AMER', 'created_at' => '2026-11-02T10:00:00Z'],
        ] as $index => $row) {
            DataRecord::factory()->create([
                'organization_id' => $this->organization->id,
                'dataset_id' => $dataset->id,
                'external_id' => (string) $index,
                'data' => $row,
            ]);
        }
    }

    public function test_generation_writes_both_a_tree_and_legacy_widgets(): void
    {
        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $layout = Dashboard::centralFor($this->organization->id)->layout;

        $this->assertArrayHasKey('tree', $layout);
        $this->assertArrayHasKey('widgets', $layout);
        $this->assertSame(Catalog::VERSION, $layout['catalog_version']);
        $this->assertSame([], (new Validator)->validate($layout['tree'])->errors());
    }

    public function test_the_tree_covers_the_generated_widgets(): void
    {
        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $layout = Dashboard::centralFor($this->organization->id)->layout;

        $widgetIds = array_column($layout['widgets'], 'id');
        $nodeIds = [];

        foreach ($layout['tree']['children'] as $section) {
            foreach ($section['children'] as $node) {
                $nodeIds[] = $node['id'];
            }
        }

        sort($widgetIds);
        sort($nodeIds);

        $this->assertSame($widgetIds, $nodeIds);
    }

    public function test_regeneration_preserves_user_nodes(): void
    {
        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $dashboard = Dashboard::centralFor($this->organization->id);
        $layout = $dashboard->layout;
        $preservedId = $layout['tree']['children'][0]['children'][0]['id'];
        $layout['tree']['children'][0]['children'][0]['meta']['origin'] = 'user';
        $dashboard->forceFill(['layout' => $layout])->save();

        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $node = $this->findNode(Dashboard::centralFor($this->organization->id)->layout['tree'], $preservedId);

        $this->assertNotNull($node);
        $this->assertSame('user', $node['meta']['origin']);
    }

    public function test_regeneration_does_not_clobber_legacy_widgets(): void
    {
        $dashboard = Dashboard::centralFor($this->organization->id);

        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $dashboard = Dashboard::centralFor($this->organization->id);
        $dashboard->forceFill([
            'layout' => [...$dashboard->layout, 'legacy_widgets' => [['template' => 'stat_card']]],
        ])->save();

        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $this->assertSame([['template' => 'stat_card']], Dashboard::centralFor($this->organization->id)->layout['legacy_widgets']);
    }

    public function test_dataset_dashboards_also_get_a_tree(): void
    {
        (new DashboardGenerator)->generateForOrganization($this->organization->id);

        $datasetDashboard = Dashboard::withoutGlobalScopes()
            ->where('organization_id', $this->organization->id)
            ->where('scope', 'dataset')
            ->first();

        $this->assertNotNull($datasetDashboard);
        $this->assertSame([], (new Validator)->validate($datasetDashboard->layout['tree'])->errors());
        $this->assertSame(Catalog::VERSION, $datasetDashboard->layout['catalog_version']);
    }

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>|null
     */
    private function findNode(array $tree, string $id): ?array
    {
        if (($tree['id'] ?? null) === $id) {
            return $tree;
        }

        foreach ($tree['children'] ?? [] as $child) {
            $found = $this->findNode($child, $id);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
