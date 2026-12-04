<?php

namespace Tests\Feature;

use App\Models\Dashboard;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnomalyFlagSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_anomaly_flag_snapshot_detects_a_spike(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        // 12 old records at 100, then 5 recent records at 400.
        foreach (range(1, 12) as $index) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'data' => ['amount' => 100],
            ]);
        }
        foreach (range(1, 5) as $index) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'data' => ['amount' => 400],
            ]);
        }

        $dashboard = Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'confirmed',
            'layout' => ['widgets' => [[
                'id' => 'w_anomaly',
                'template' => 'anomaly_flag',
                'title' => 'Amount anomaly',
                'dataset_id' => $dataset->id,
                'params' => ['metric' => 'amount'],
                'origin' => 'ai_accepted',
                'hidden' => false,
                'section' => 'overview',
            ]]],
        ]);

        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $snapshot = $dashboard->snapshots()->firstOrFail();
        $data = $snapshot->data;

        // Baseline: mean over all 17 sampled records = (12*100 + 5*400) / 17 ≈ 188.24.
        // Value: mean of the latest 10 records (5×400 + 5×100) = 250.
        $this->assertEqualsWithDelta(188.2, $data['baseline'], 0.1);
        $this->assertEqualsWithDelta(250.0, $data['value'], 0.1);
        $this->assertEqualsWithDelta((250.0 - 188.2) / 188.2, $data['deviation'], 0.01);
        $this->assertSame('spike', $data['direction']);
        $this->assertSame(17, $data['sample_size']);
        $this->assertSame('amount', $data['metric']);
    }

    public function test_anomaly_flag_snapshot_returns_null_direction_without_deviation(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        foreach (range(1, 13) as $index) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'data' => ['amount' => 100],
            ]);
        }

        $dashboard = Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'confirmed',
            'layout' => ['widgets' => [[
                'id' => 'w_anomaly',
                'template' => 'anomaly_flag',
                'title' => 'Amount anomaly',
                'dataset_id' => $dataset->id,
                'params' => ['metric' => 'amount'],
                'origin' => 'ai_accepted',
                'hidden' => false,
                'section' => 'overview',
            ]]],
        ]);

        (new SnapshotBuilder)->buildForDashboard($dashboard);

        $data = $dashboard->snapshots()->firstOrFail()->data;

        $this->assertNull($data['direction']);
        $this->assertEqualsWithDelta(0.0, $data['deviation'], 0.0001);
        $this->assertEqualsWithDelta(100.0, $data['baseline'], 0.0001);
        $this->assertEqualsWithDelta(100.0, $data['value'], 0.0001);
    }
}
