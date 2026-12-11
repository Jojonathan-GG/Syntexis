<?php

namespace Tests\Feature\A2ui;

use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\A2ui\Data\QueryRegistry;
use App\Services\A2ui\Data\QuerySpec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueryRegistryTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Dataset $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->dataset = Dataset::factory()->create([
            'organization_id' => $this->organization->id,
            'record_count' => 1,
            'freshness_at' => now(),
        ]);

        DataRecord::factory()->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            'data' => ['total' => 10, 'date' => '2026-01-01', 'status' => 'paid', 'region' => 'EMEA'],
        ]);
    }

    public function test_every_registered_query_has_a_name_and_resolves(): void
    {
        $registry = new QueryRegistry($this->organization->id);

        $this->assertCount(11, $registry->names());

        foreach ($registry->names() as $name) {
            $this->assertNotNull($registry->make(new QuerySpec($name, $this->dataset->id, [])), $name);
            $this->assertSame($name, $registry->make(new QuerySpec($name, $this->dataset->id, []))->name());
        }
    }

    public function test_every_registered_query_runs_with_its_required_params(): void
    {
        $paramsFor = [
            'stat_aggregate' => ['agg' => 'sum', 'field' => 'total'],
            'time_series' => ['x' => 'date', 'y' => 'total', 'agg' => 'sum'],
            'top_n' => ['group_by' => 'status', 'agg' => 'count', 'n' => 5],
            'breakdown' => ['field' => 'status'],
            'anomaly_flag' => ['metric' => 'total'],
        ];
        $registry = new QueryRegistry($this->organization->id);

        foreach ($registry->names() as $name) {
            $result = $registry->run(new QuerySpec($name, $this->dataset->id, $paramsFor[$name] ?? []));

            $this->assertNotNull($result, $name);
            $this->assertIsArray($result->payload, $name);
        }
    }

    public function test_a_query_that_produces_no_payload_yields_no_result(): void
    {
        $result = (new QueryRegistry($this->organization->id))
            ->run(new QuerySpec('anomaly_flag', $this->dataset->id, []));

        $this->assertNull($result);
    }

    public function test_run_returns_a_result_keyed_by_spec(): void
    {
        $spec = new QuerySpec('stat_aggregate', $this->dataset->id, ['agg' => 'sum', 'field' => 'total']);

        $result = (new QueryRegistry($this->organization->id))->run($spec);

        $this->assertSame($spec->key(), $result->key);
        $this->assertSame(10, (int) $result->payload['value']);
    }

    public function test_unknown_query_name_resolves_to_null_and_run_returns_null(): void
    {
        $registry = new QueryRegistry(1);

        $this->assertNull($registry->make(new QuerySpec('nope', null, [])));
        $this->assertNull($registry->run(new QuerySpec('nope', null, [])));
    }

    public function test_queries_scoped_to_another_organization_return_empty_data(): void
    {
        $stranger = Organization::factory()->create();
        $registry = new QueryRegistry($stranger->id);

        $result = $registry->run(new QuerySpec('alerts_feed', null, []));

        $this->assertSame([], $result->payload['alerts']);
    }

    public function test_breakdown_aggregates_a_measure_per_group(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'EMEA', 'revenue_usd' => '10.5']]);
        DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'EMEA', 'revenue_usd' => '4.5']]);
        DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'AMER', 'revenue_usd' => '2']]);

        $result = (new QueryRegistry($organization->id))->run(new QuerySpec('breakdown', $dataset->id, [
            'field' => 'region', 'value' => 'revenue_usd', 'agg' => 'sum',
        ]));

        $this->assertEquals([['label' => 'EMEA', 'value' => 15], ['label' => 'AMER', 'value' => 2]], $result->payload['segments']);
    }

    public function test_breakdown_accepts_the_group_by_alias(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
        DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'EMEA', 'revenue_usd' => '10.5']]);
        DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'EMEA', 'revenue_usd' => '4.5']]);
        DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'AMER', 'revenue_usd' => '2']]);

        $result = (new QueryRegistry($organization->id))->run(new QuerySpec('breakdown', $dataset->id, [
            'group_by' => 'region', 'value' => 'revenue_usd', 'agg' => 'sum',
        ]));

        $this->assertEquals([['label' => 'EMEA', 'value' => 15], ['label' => 'AMER', 'value' => 2]], $result->payload['segments']);
    }
}
