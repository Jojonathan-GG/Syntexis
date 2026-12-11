<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\User;
use App\Services\A2ui\Translation\WidgetTranslator;
use App\Services\Dashboard\DashboardGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_a_draft_dataset_dashboard_from_schema(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        $dataset = $this->datasetFor($organization, 'Orders', [
            ['name' => 'amount', 'type' => 'number'],
            ['name' => 'region', 'type' => 'string'],
            ['name' => 'created_at', 'type' => 'string'],
        ]);

        foreach ([
            ['amount' => 100, 'region' => 'EMEA', 'created_at' => '2026-11-01T10:00:00Z'],
            ['amount' => 200, 'region' => 'AMER', 'created_at' => '2026-11-02T10:00:00Z'],
            ['amount' => 300, 'region' => 'APAC', 'created_at' => '2026-11-03T10:00:00Z'],
        ] as $index => $row) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'external_id' => (string) $index,
                'data' => $row,
            ]);
        }

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $dashboard = Dashboard::forDataset($organization->id, $dataset->id);
        $this->assertNotNull($dashboard);
        $this->assertSame('draft', $dashboard->status);

        $widgets = $dashboard->widgets();
        $this->assertContains('stat_card', array_column($widgets, 'template'));
        $this->assertContains('line_chart', array_column($widgets, 'template'));
        $this->assertContains('category_breakdown', array_column($widgets, 'template'));
        $this->assertContains('freshness_indicator', array_column($widgets, 'template'));

        $statCard = $this->widgetByTemplate($widgets, 'stat_card');
        $this->assertSame('amount', $statCard['params']['field']);

        $lineChart = $this->widgetByTemplate($widgets, 'line_chart');
        $this->assertSame('created_at', $lineChart['params']['x']);
        $this->assertSame('amount', $lineChart['params']['y']);

        $breakdown = $this->widgetByTemplate($widgets, 'category_breakdown');
        $this->assertSame('region', $breakdown['params']['field']);

        foreach ($widgets as $widget) {
            $this->assertNotSame('', $widget['id']);
            $this->assertNotSame('', $widget['title']);
            $this->assertSame('generated', $widget['origin']);
            $this->assertNotNull(WidgetTranslator::toNode($widget));
        }
    }

    public function test_empty_dataset_yields_only_freshness_widget(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $dataset = $this->datasetFor($organization, 'Empty', [
            ['name' => 'amount', 'type' => 'number'],
        ]);

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $widgets = Dashboard::forDataset($organization->id, $dataset->id)?->widgets() ?? [];

        $this->assertCount(1, $widgets);
        $this->assertSame('freshness_indicator', $widgets[0]['template']);
    }

    public function test_generation_is_idempotent_for_drafts(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $dataset = $this->datasetFor($organization, 'Orders', [
            ['name' => 'amount', 'type' => 'number'],
            ['name' => 'region', 'type' => 'string'],
        ]);

        foreach ([
            ['amount' => 100, 'region' => 'EMEA'],
            ['amount' => 200, 'region' => 'AMER'],
        ] as $index => $row) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'external_id' => (string) $index,
                'data' => $row,
            ]);
        }

        $generator = new DashboardGenerator;
        $generator->generateForOrganization($organization->id);
        $firstIds = array_column(Dashboard::forDataset($organization->id, $dataset->id)->widgets(), 'id');

        $generator->generateForOrganization($organization->id);
        $secondDashboard = Dashboard::forDataset($organization->id, $dataset->id);
        $secondIds = array_column($secondDashboard->widgets(), 'id');

        $this->assertSame('draft', $secondDashboard->status);
        $this->assertSame($firstIds, $secondIds);
    }

    public function test_composes_central_draft_from_multiple_datasets(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        $firstDataset = $this->datasetFor($organization, 'Orders', [
            ['name' => 'amount', 'type' => 'number'],
            ['name' => 'region', 'type' => 'string'],
            ['name' => 'created_at', 'type' => 'string'],
        ]);
        $secondDataset = $this->datasetFor($organization, 'Products', [
            ['name' => 'price', 'type' => 'number'],
            ['name' => 'category', 'type' => 'string'],
        ]);

        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $firstDataset->id,
            'data' => ['amount' => 50, 'region' => 'EMEA', 'created_at' => '2026-11-01T10:00:00Z'],
        ]);
        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $secondDataset->id,
            'data' => ['price' => 25, 'category' => 'Hardware'],
        ]);
        Pipeline::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $firstDataset->id,
        ]);

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $dashboard = Dashboard::centralFor($organization->id);
        $this->assertNotNull($dashboard);
        $this->assertSame('draft', $dashboard->status);

        $widgets = $dashboard->widgets();
        $datasetIds = array_column(array_filter($widgets, fn (array $widget): bool => $widget['dataset_id'] !== null), 'dataset_id');
        $this->assertContains($firstDataset->id, $datasetIds);
        $this->assertContains($secondDataset->id, $datasetIds);
        $this->assertLessThanOrEqual(6, count(array_filter($widgets, fn (array $widget): bool => $widget['dataset_id'] === $firstDataset->id)));
        $this->assertLessThanOrEqual(6, count(array_filter($widgets, fn (array $widget): bool => $widget['dataset_id'] === $secondDataset->id)));
        $this->assertSame(['pipeline_stats', 'run_volume_chart', 'alerts_feed', 'activity_feed', 'top_datasets'], array_values(array_intersect(['pipeline_stats', 'run_volume_chart', 'alerts_feed', 'activity_feed', 'top_datasets'], array_column($widgets, 'template'))));
        $this->assertSame(1, count(array_filter($widgets, fn (array $widget): bool => $widget['template'] === 'freshness_indicator')));
    }

    public function test_operational_templates_omitted_without_pipelines(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $this->datasetFor($organization, 'Orders', [['name' => 'amount', 'type' => 'number']]);

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $templates = array_column(Dashboard::centralFor($organization->id)->widgets(), 'template');
        $this->assertSame([], array_values(array_intersect(['pipeline_stats', 'run_volume_chart', 'alerts_feed', 'activity_feed', 'top_datasets'], $templates)));
    }

    public function test_confirmed_central_dashboard_receives_proposals_not_changes(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $firstDataset = $this->datasetFor($organization, 'Original', [['name' => 'amount', 'type' => 'number']]);

        (new DashboardGenerator)->generateForOrganization($organization->id);
        $dashboard = Dashboard::centralFor($organization->id);
        $originalWidgets = $dashboard->widgets();
        $dashboard->forceFill(['status' => 'confirmed', 'version' => 1])->save();

        $newDataset = $this->datasetFor($organization, 'New Orders', [['name' => 'total', 'type' => 'number']]);
        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $newDataset->id,
            'data' => ['total' => 75],
        ]);

        (new DashboardGenerator)->generateForOrganization($organization->id);

        $dashboard->refresh();
        $this->assertSame('confirmed', $dashboard->status);
        $this->assertSame(1, $dashboard->version);
        $this->assertSame(count($originalWidgets), count($dashboard->widgets()));
        $this->assertDatabaseHas('dashboard_proposals', [
            'dashboard_id' => $dashboard->id,
            'kind' => 'insert',
            'origin' => 'engine',
            'status' => 'pending',
        ]);
        $this->assertSame($newDataset->id, DashboardProposal::where('dashboard_id', $dashboard->id)->first()->payload['node']['binding']['dataset_id']);
        $this->assertNotNull(Dashboard::forDataset($organization->id, $firstDataset->id));
    }

    public function test_no_duplicate_proposals_on_repeated_generation(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $this->datasetFor($organization, 'Original', [['name' => 'amount', 'type' => 'number']]);

        $generator = new DashboardGenerator;
        $generator->generateForOrganization($organization->id);
        Dashboard::centralFor($organization->id)->forceFill(['status' => 'confirmed'])->save();

        $dataset = $this->datasetFor($organization, 'New', [['name' => 'total', 'type' => 'number']]);
        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
            'data' => ['total' => 99],
        ]);

        $generator->generateForOrganization($organization->id);
        $generator->generateForOrganization($organization->id);

        $this->assertSame(1, DashboardProposal::where('dashboard_id', Dashboard::centralFor($organization->id)->id)
            ->where('status', 'pending')
            ->count());
    }

    private function userFor(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }

    private function datasetFor(Organization $organization, string $name, array $schema): Dataset
    {
        return Dataset::factory()->create([
            'organization_id' => $organization->id,
            'name' => $name,
            'schema_json' => $schema,
            'record_count' => 0,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $widgets
     * @return array<string, mixed>
     */
    private function widgetByTemplate(array $widgets, string $template): array
    {
        foreach ($widgets as $widget) {
            if ($widget['template'] === $template) {
                return $widget;
            }
        }

        $this->fail(sprintf('Expected widget template [%s] was not generated.', $template));
    }
}
