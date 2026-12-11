<?php

namespace Tests\Feature\A2ui;

use App\Models\Dataset;
use App\Models\Organization;
use App\Services\A2ui\ProposalParser;
use App\Services\Dashboard\PromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalParserTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Dataset $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->dataset = Dataset::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_insert_proposals_carry_a_validated_node(): void
    {
        $entries = ProposalParser::parse($this->payload([
            'proposals' => [[
                'op' => 'insert',
                'parent_id' => 'root',
                'index' => 0,
                'node' => [
                    'id' => 'n9',
                    'component' => 'metric',
                    'props' => ['label' => 'Revenue'],
                    'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $this->dataset->id, 'params' => ['agg' => 'sum', 'field' => 'total']],
                ],
                'rationale' => 'Revenue is your top field.',
            ]],
        ]), $this->organization->id);

        $this->assertCount(1, $entries);
        $this->assertSame('insert', $entries[0]['op']);
        $this->assertNotSame('root', $entries[0]['node']['id']);
        $this->assertSame('metric', $entries[0]['node']['component']);
        $this->assertSame('Revenue is your top field.', $entries[0]['rationale']);
    }

    public function test_insert_with_a_legacy_template_node_is_translated_to_a_component(): void
    {
        // Llama-class models commonly answer with the legacy widget vocabulary
        // ("template") instead of the catalog vocabulary ("component").
        $entries = ProposalParser::parse($this->payload([
            'proposals' => [[
                'op' => 'insert',
                'parent_id' => 'root',
                'index' => 0,
                'node' => [
                    'template' => 'stat_card',
                    'title' => 'Revenue total',
                    'dataset_id' => $this->dataset->id,
                    'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $this->dataset->id, 'params' => ['agg' => 'sum', 'field' => 'total']],
                ],
                'rationale' => 'Revenue is your top field.',
            ]],
        ]), $this->organization->id);

        $this->assertCount(1, $entries);
        $this->assertSame('metric', $entries[0]['node']['component']);
    }

    public function test_insert_with_a_component_name_under_template_key_is_translated(): void
    {
        // Models also answer with the catalog component name under "template".
        $entries = ProposalParser::parse($this->payload([
            'proposals' => [[
                'op' => 'insert',
                'parent_id' => 'root',
                'index' => 0,
                'node' => [
                    'template' => 'metric',
                    'title' => 'Revenue total',
                    'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $this->dataset->id, 'params' => ['agg' => 'sum', 'field' => 'total']],
                ],
                'rationale' => 'Revenue is your top field.',
            ]],
        ]), $this->organization->id);

        $this->assertCount(1, $entries);
        $this->assertSame('metric', $entries[0]['node']['component']);
        $this->assertSame('Revenue total', $entries[0]['node']['props']['label']);
    }

    public function test_insert_with_an_unknown_component_is_dropped(): void
    {
        $entries = ProposalParser::parse($this->payload(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => ['id' => 'n9', 'component' => 'svg_payload', 'props' => []],
            'rationale' => 'x',
        ]]]), $this->organization->id);

        $this->assertSame([], $entries);
    }

    public function test_insert_of_a_system_only_component_is_dropped(): void
    {
        $entries = ProposalParser::parse($this->payload(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => ['id' => 'n9', 'component' => 'unavailable', 'props' => ['reason' => 'dataset_missing']],
            'rationale' => 'x',
        ]]]), $this->organization->id);

        $this->assertSame([], $entries);
    }

    public function test_retitle_and_move_require_a_node_id(): void
    {
        $this->assertSame([], ProposalParser::parse($this->payload(['proposals' => [
            ['op' => 'retitle', 'title' => 'New', 'rationale' => 'x'],
            ['op' => 'move', 'index' => 1, 'rationale' => 'x'],
        ]]), $this->organization->id));
    }

    public function test_retitle_and_move_are_kept_with_a_node_id(): void
    {
        $entries = ProposalParser::parse($this->payload(['proposals' => [
            ['op' => 'retitle', 'node_id' => 'n1', 'title' => 'New', 'rationale' => 'x'],
            ['op' => 'move', 'node_id' => 'n2', 'index' => 1, 'rationale' => 'y'],
        ]]), $this->organization->id);

        $this->assertCount(2, $entries);
        $this->assertSame('retitle', $entries[0]['op']);
        $this->assertSame('n1', $entries[0]['node_id']);
        $this->assertSame('New', $entries[0]['title']);
        $this->assertSame('move', $entries[1]['op']);
        $this->assertSame(1, $entries[1]['index']);
    }

    public function test_binding_to_another_organizations_dataset_is_dropped(): void
    {
        $otherDataset = Dataset::factory()->create();

        $entries = ProposalParser::parse($this->payload(['proposals' => [[
            'op' => 'insert',
            'parent_id' => 'root',
            'index' => 0,
            'node' => [
                'id' => 'n9',
                'component' => 'metric',
                'props' => ['label' => 'X'],
                'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $otherDataset->id, 'params' => []],
            ],
            'rationale' => 'x',
        ]]]), $this->organization->id);

        $this->assertSame([], $entries);
    }

    public function test_more_than_five_proposals_is_truncated(): void
    {
        $proposals = array_fill(0, 8, ['op' => 'retitle', 'node_id' => 'n1', 'title' => 'T', 'rationale' => 'x']);

        $this->assertCount(
            PromptBuilder::MAX_WIDGETS,
            ProposalParser::parse($this->payload(['proposals' => $proposals]), $this->organization->id),
        );
    }

    public function test_unparseable_output_yields_no_proposals(): void
    {
        $this->assertSame([], ProposalParser::parse('the model rambled', $this->organization->id));
        $this->assertSame([], ProposalParser::parse('{"proposals": "nope"}', $this->organization->id));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function payload(array $payload): string
    {
        return (string) json_encode($payload);
    }
}
