<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dashboard\DashboardGenerator;
use App\Services\Dashboard\WidgetTemplates;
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
            $this->assertSame([], WidgetTemplates::validateInstance($widget));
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
