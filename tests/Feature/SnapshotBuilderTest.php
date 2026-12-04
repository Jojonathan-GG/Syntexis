<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DashboardSnapshot;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\User;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SnapshotBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_stat_card_snapshot_sums_the_sampled_field(): void
    {
        [$organization, $dataset] = $this->datasetContext([
            ['amount' => 100], ['amount' => 200], ['amount' => 300],
        ]);
        $dashboard = $this->dashboardFor($organization, [$this->widget('stat_card', $dataset, ['agg' => 'sum', 'field' => 'amount'])]);

        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $snapshot = DashboardSnapshot::where('dashboard_id', $dashboard->id)->first();
        $this->assertNotNull($snapshot);
        $this->assertSame(600, $snapshot->data['value']);
    }

    public function test_line_chart_snapshot_groups_by_day(): void
    {
        [$organization, $dataset] = $this->datasetContext([
            ['created_at' => '2026-11-01T10:00:00Z', 'amount' => 100],
            ['created_at' => '2026-11-01T14:00:00Z', 'amount' => 50],
            ['created_at' => '2026-11-02T10:00:00Z', 'amount' => 200],
        ]);
        $dashboard = $this->dashboardFor($organization, [$this->widget('line_chart', $dataset, ['x' => 'created_at', 'y' => 'amount', 'agg' => 'sum'])]);

        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $points = DashboardSnapshot::where('dashboard_id', $dashboard->id)->first()->data['points'];
        $this->assertCount(2, $points);
        $this->assertSame('Nov 01', $points[0]['label']);
        $this->assertSame(150, $points[0]['value']);
        $this->assertSame('Nov 02', $points[1]['label']);
        $this->assertSame(200, $points[1]['value']);
    }

    public function test_top_n_table_snapshot_ranks_and_caps(): void
    {
        [$organization, $dataset] = $this->datasetContext([
            ['region' => 'EMEA'], ['region' => 'EMEA'], ['region' => 'EMEA'],
            ['region' => 'AMER'], ['region' => 'AMER'], ['region' => 'APAC'],
        ]);
        $dashboard = $this->dashboardFor($organization, [$this->widget('top_n_table', $dataset, ['group_by' => 'region', 'agg' => 'count', 'n' => 2])]);

        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $rows = DashboardSnapshot::where('dashboard_id', $dashboard->id)->first()->data['rows'];
        $this->assertCount(2, $rows);
        $this->assertSame(['EMEA', 'AMER'], array_column($rows, 'label'));
        $this->assertSame([3, 2], array_column($rows, 'value'));
    }

    public function test_operational_snapshot_reads_org_queries(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        Dataset::factory()->create(['organization_id' => $organization->id]);
        Pipeline::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'status' => 'active']);
        $dashboard = $this->dashboardFor($organization, [$this->widget('pipeline_stats', null, [])]);

        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $data = DashboardSnapshot::where('dashboard_id', $dashboard->id)->first()->data;
        $this->assertGreaterThanOrEqual(0, $data['connections']);
        $this->assertSame(1, $data['activePipelines']);
        $this->assertArrayHasKey('records', $data);
        $this->assertArrayHasKey('successRate', $data);
    }

    public function test_build_widget_computes_a_single_snapshot(): void
    {
        [$organization, $dataset] = $this->datasetContext([['amount' => 100]]);
        $firstWidget = $this->widget('stat_card', $dataset, ['agg' => 'sum', 'field' => 'amount']);
        $dashboard = $this->dashboardFor($organization, [$firstWidget]);
        $builder = new SnapshotBuilder;
        $builder->buildForDashboard($dashboard);

        $secondWidget = $this->widget('stat_card', $dataset, ['agg' => 'count']);
        $builder->buildWidget($dashboard, $secondWidget);

        $this->assertSame(2, DashboardSnapshot::where('dashboard_id', $dashboard->id)->count());
        $this->assertDatabaseHas('dashboard_snapshots', [
            'dashboard_id' => $dashboard->id,
            'key' => SnapshotBuilder::keyFor($secondWidget),
        ]);
    }

    /** @return array{Organization, Dataset} */
    private function datasetContext(array $rows): array
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'record_count' => count($rows),
            'freshness_at' => now(),
        ]);

        foreach ($rows as $index => $row) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'external_id' => (string) $index,
                'data' => $row,
            ]);
        }

        return [$organization, $dataset];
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

    private function dashboardFor(Organization $organization, array $widgets): Dashboard
    {
        return Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'layout' => ['widgets' => $widgets],
        ]);
    }

    private function widget(string $template, ?Dataset $dataset, array $params): array
    {
        return [
            'id' => 'w_'.uniqid(),
            'template' => $template,
            'title' => ucfirst(str_replace('_', ' ', $template)),
            'dataset_id' => $dataset?->id,
            'params' => $params,
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
