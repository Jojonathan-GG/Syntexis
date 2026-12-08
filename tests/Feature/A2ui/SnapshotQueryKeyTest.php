<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\A2ui\Data\QuerySpec;
use App\Services\Dashboard\SnapshotBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnapshotQueryKeyTest extends TestCase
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
        ]);

        DataRecord::factory()->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            'data' => ['total' => 10],
        ]);
    }

    public function test_two_widgets_with_the_same_query_share_one_snapshot(): void
    {
        $dashboard = $this->dashboard();
        $widgetA = $this->widget('stat_card', 'Revenue', ['agg' => 'sum', 'field' => 'total']);
        $widgetB = $this->widget('stat_card', 'Total revenue', ['agg' => 'sum', 'field' => 'total']);

        $builder = new SnapshotBuilder;
        $builder->buildWidget($dashboard, $widgetA);
        $builder->buildWidget($dashboard, $widgetB);

        $this->assertSame(SnapshotBuilder::keyFor($widgetA), SnapshotBuilder::keyFor($widgetB));
        $this->assertDatabaseCount('dashboard_snapshots', 1);
    }

    public function test_key_for_matches_the_query_spec_key(): void
    {
        $widget = ['template' => 'stat_card', 'dataset_id' => 3, 'params' => ['agg' => 'sum', 'field' => 'total']];

        $this->assertSame(
            (new QuerySpec('stat_aggregate', 3, ['agg' => 'sum', 'field' => 'total']))->key(),
            SnapshotBuilder::keyFor($widget),
        );
    }

    public function test_key_for_ignores_param_order(): void
    {
        $first = ['template' => 'stat_card', 'dataset_id' => 3, 'params' => ['agg' => 'sum', 'field' => 'total']];
        $second = ['template' => 'stat_card', 'dataset_id' => 3, 'params' => ['field' => 'total', 'agg' => 'sum']];

        $this->assertSame(SnapshotBuilder::keyFor($first), SnapshotBuilder::keyFor($second));
    }

    public function test_key_for_an_unknown_template_is_empty(): void
    {
        $this->assertSame('', SnapshotBuilder::keyFor(['template' => 'retired_template', 'params' => []]));
    }

    public function test_line_and_bar_charts_share_their_snapshot(): void
    {
        $dashboard = $this->dashboard();
        $line = $this->widget('line_chart', 'Revenue over time', ['x' => 'date', 'y' => 'total', 'agg' => 'sum']);
        $bar = $this->widget('bar_chart', 'Revenue bars', ['x' => 'date', 'y' => 'total', 'agg' => 'sum']);
        DataRecord::factory()->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            'data' => ['total' => 4, 'date' => '2026-01-02'],
        ]);

        $builder = new SnapshotBuilder;
        $builder->buildWidget($dashboard, $line);
        $builder->buildWidget($dashboard, $bar);

        $this->assertSame(SnapshotBuilder::keyFor($line), SnapshotBuilder::keyFor($bar));
        $this->assertDatabaseCount('dashboard_snapshots', 1);
    }

    private function dashboard(): Dashboard
    {
        return Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => []],
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function widget(string $template, string $title, array $params): array
    {
        return [
            'id' => 'w_'.uniqid(),
            'template' => $template,
            'title' => $title,
            'dataset_id' => $this->dataset->id,
            'params' => $params,
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
