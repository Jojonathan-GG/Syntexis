<?php

namespace Tests\Unit;

use App\Models\Dataset;
use App\Models\Organization;
use App\Services\Dashboard\CuratorResponseParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CuratorResponseParserTest extends TestCase
{
    use RefreshDatabase;

    public function test_parses_a_valid_add_widget_proposal(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $response = json_encode(['proposals' => [[
            'action' => 'add_widget',
            'template' => 'line_chart',
            'title' => 'Amount over time',
            'dataset_id' => $dataset->id,
            'params' => ['x' => 'created_at', 'y' => 'amount', 'agg' => 'sum'],
            'rationale' => 'Your data trends over time.',
        ]]]);

        $proposals = CuratorResponseParser::parse((string) $response, $organization->id);

        $this->assertCount(1, $proposals);
        $this->assertSame('add_widget', $proposals[0]['action']);
        $this->assertSame('line_chart', $proposals[0]['template']);
        $this->assertSame($dataset->id, $proposals[0]['dataset_id']);
        $this->assertSame('Amount over time', $proposals[0]['title']);
        $this->assertSame('Your data trends over time.', $proposals[0]['rationale']);
    }

    public function test_drops_entries_with_unknown_template(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $response = json_encode(['proposals' => [
            ['action' => 'add_widget', 'template' => 'nonsense', 'title' => 'Nonsense', 'dataset_id' => $dataset->id, 'params' => [], 'rationale' => 'Why.'],
            ['action' => 'add_widget', 'template' => 'stat_card', 'title' => 'Keep me', 'dataset_id' => $dataset->id, 'params' => ['agg' => 'count'], 'rationale' => 'Why.'],
        ]]);

        $proposals = CuratorResponseParser::parse((string) $response, $organization->id);

        $this->assertCount(1, $proposals);
        $this->assertSame('Keep me', $proposals[0]['title']);
    }

    public function test_drops_entries_failing_param_validation(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $response = json_encode(['proposals' => [
            ['action' => 'add_widget', 'template' => 'line_chart', 'title' => 'Broken', 'dataset_id' => $dataset->id, 'params' => ['y' => 'amount', 'agg' => 'sum'], 'rationale' => 'Why.'],
        ]]);

        $this->assertSame([], CuratorResponseParser::parse((string) $response, $organization->id));
    }

    public function test_drops_entries_with_foreign_dataset_id(): void
    {
        $organizationA = Organization::factory()->create();
        $organizationB = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organizationA->id]);

        $response = json_encode(['proposals' => [[
            'action' => 'add_widget',
            'template' => 'stat_card',
            'title' => 'Steal',
            'dataset_id' => $dataset->id,
            'params' => ['agg' => 'count'],
            'rationale' => 'Why.',
        ]]]);

        $this->assertSame([], CuratorResponseParser::parse((string) $response, $organizationB->id));
    }

    public function test_drops_unknown_actions_and_missing_rationale(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $response = json_encode(['proposals' => [
            ['action' => 'delete_everything', 'template' => null, 'title' => 'Bad action', 'dataset_id' => null, 'params' => null, 'rationale' => 'Why.'],
            ['action' => 'add_widget', 'template' => 'stat_card', 'title' => 'No rationale', 'dataset_id' => $dataset->id, 'params' => ['agg' => 'count']],
        ]]);

        $this->assertSame([], CuratorResponseParser::parse((string) $response, $organization->id));
    }

    public function test_malformed_json_returns_empty_array(): void
    {
        $organization = Organization::factory()->create();

        $this->assertSame([], CuratorResponseParser::parse('not json at all', $organization->id));
    }

    public function test_caps_proposals_at_five(): void
    {
        $organization = Organization::factory()->create();
        $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);

        $entries = [];
        foreach (range(1, 6) as $index) {
            $entries[] = [
                'action' => 'add_widget',
                'template' => 'stat_card',
                'title' => 'Widget '.$index,
                'dataset_id' => $dataset->id,
                'params' => ['agg' => 'count'],
                'rationale' => 'Why.',
            ];
        }

        $proposals = CuratorResponseParser::parse((string) json_encode(['proposals' => $entries]), $organization->id);

        $this->assertCount(5, $proposals);
    }
}
