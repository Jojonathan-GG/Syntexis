<?php

namespace Tests\Feature\A2ui;

use App\Jobs\AiDashboardCurator;
use App\Models\Dashboard;
use App\Models\DashboardProposal;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\A2ui\NodeOperations;
use App\Services\A2ui\Translation\WidgetTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalApplyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Dashboard $dashboard;

    private Dataset $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->actingAs(User::factory()->create(['organization_id' => $this->organization->id, 'role' => 'admin']));

        $this->dataset = Dataset::factory()->create(['organization_id' => $this->organization->id]);

        $widgets = [
            $this->widget('n1', 'First'),
            $this->widget('n2', 'Second'),
        ];

        $this->dashboard = Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => $widgets, 'tree' => WidgetTranslator::toTree($widgets)],
        ]);
    }

    public function test_accepting_an_insert_adds_the_node(): void
    {
        $proposal = $this->proposal('insert', [
            'op' => 'insert',
            'node_id' => null,
            'parent_id' => 'root',
            'index' => 0,
            'node' => $this->metricNode('n9'),
            'title' => null,
            'rationale' => 'Revenue is your top field.',
        ]);

        $this->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();

        $this->assertNotNull(NodeOperations::find($this->dashboard->refresh()->layout['tree'], 'n9'));
        $this->assertSame('accepted', $proposal->refresh()->status);
    }

    public function test_accepting_a_retitle_renames_the_node(): void
    {
        $proposal = $this->proposal('retitle', [
            'op' => 'retitle',
            'node_id' => 'n1',
            'parent_id' => null,
            'index' => null,
            'node' => null,
            'title' => 'Renamed',
            'rationale' => 'Clearer.',
        ]);

        $this->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();

        $node = NodeOperations::find($this->dashboard->refresh()->layout['tree'], 'n1');

        $this->assertSame('Renamed', $node['meta']['title']);
        $this->assertSame('accepted', $proposal->refresh()->status);
    }

    public function test_accepting_a_proposal_whose_target_was_deleted_dismisses_it(): void
    {
        $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'n1']);

        $proposal = $this->proposal('retitle', [
            'op' => 'retitle',
            'node_id' => 'n1',
            'parent_id' => null,
            'index' => null,
            'node' => null,
            'title' => 'New',
            'rationale' => 'x',
        ]);

        $this->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();

        $this->assertSame('dismissed', $proposal->refresh()->status);
    }

    public function test_accepting_is_organization_scoped(): void
    {
        $foreign = DashboardProposal::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'dashboard_id' => Dashboard::factory()->create(['organization_id' => Organization::factory()->create()->id])->id,
            'kind' => 'retitle',
            'payload' => ['op' => 'retitle', 'node_id' => 'n1', 'title' => 'X', 'rationale' => 'x'],
        ]);

        $this->post(route('dashboard.proposals.accept', $foreign))->assertNotFound();
    }

    public function test_a_deploy_era_proposal_without_an_op_still_applies(): void
    {
        $proposal = $this->proposal('widget', $this->widget('n7', 'Legacy widget'));

        $this->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();

        $this->assertSame('accepted', $proposal->refresh()->status);
    }

    public function test_the_curator_persists_an_op_payload(): void
    {
        $this->assertNotNull($this->proposal('insert', [
            'op' => 'insert',
            'node_id' => null,
            'parent_id' => 'root',
            'index' => null,
            'node' => $this->metricNode('n9'),
            'title' => null,
            'rationale' => 'x',
        ]));

        $this->assertSame('insert', DashboardProposal::first()->kind);
        $this->assertSame('metric', DashboardProposal::first()->payload['node']['component']);
    }

    public function test_the_curator_job_replaces_the_legacy_parser(): void
    {
        $this->assertTrue(class_exists(AiDashboardCurator::class));
        $this->assertFalse(class_exists('App\\Services\\Dashboard\\CuratorResponseParser'));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function proposal(string $kind, array $payload): DashboardProposal
    {
        return DashboardProposal::factory()->create([
            'organization_id' => $this->organization->id,
            'dashboard_id' => $this->dashboard->id,
            'kind' => $kind,
            'origin' => 'ai',
            'payload' => $payload,
            'rationale' => $payload['rationale'] ?? 'x',
            'status' => 'pending',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function metricNode(string $id): array
    {
        return [
            'id' => $id,
            'component' => 'metric',
            'props' => ['label' => 'Revenue'],
            'binding' => [
                'name' => 'stat_aggregate',
                'dataset_id' => $this->dataset->id,
                'params' => ['agg' => 'sum', 'field' => 'total'],
            ],
            'children' => [],
            'meta' => ['title' => 'Revenue', 'hidden' => false, 'origin' => 'ai_accepted', 'section' => 'overview'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function widget(string $id, string $title): array
    {
        return [
            'id' => $id,
            'template' => 'stat_card',
            'title' => $title,
            'dataset_id' => $this->dataset->id,
            'params' => ['agg' => 'sum', 'field' => 'total'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
