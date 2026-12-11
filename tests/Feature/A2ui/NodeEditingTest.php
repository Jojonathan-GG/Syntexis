<?php

namespace Tests\Feature\A2ui;

use App\Models\Dashboard;
use App\Models\Organization;
use App\Models\User;
use App\Services\A2ui\NodeOperations;
use App\Services\A2ui\Translation\WidgetTranslator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NodeEditingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Dashboard $dashboard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'role' => 'admin']);
        $this->actingAs($user);

        $widgets = [
            $this->widget('n1', 'First'),
            $this->widget('n2', 'Second'),
            $this->widget('n3', 'Third'),
        ];

        $this->dashboard = Dashboard::factory()->create([
            'organization_id' => $this->organization->id,
            'layout' => ['widgets' => $widgets, 'tree' => WidgetTranslator::toTree($widgets)],
        ]);
    }

    public function test_removing_a_node_leaves_siblings_and_updates_legacy_widgets(): void
    {
        $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'n2'])
            ->assertRedirect();

        $layout = $this->dashboard->refresh()->layout;

        $this->assertNull(NodeOperations::find($layout['tree'], 'n2'));
        $this->assertNotNull(NodeOperations::find($layout['tree'], 'n1'));
        $this->assertCount(2, $layout['widgets']);
    }

    public function test_hiding_a_node_sets_meta_hidden_and_keeps_the_node(): void
    {
        $this->patch(route('dashboard.layout.nodes'), ['op' => 'hidden', 'node_id' => 'n1', 'value' => true])
            ->assertRedirect();

        $node = NodeOperations::find($this->dashboard->refresh()->layout['tree'], 'n1');

        $this->assertTrue($node['meta']['hidden']);
        $this->assertTrue($this->dashboard->layout['widgets'][0]['hidden']);
    }

    public function test_moving_a_node_reorders_within_its_container(): void
    {
        $this->patch(route('dashboard.layout.nodes'), ['op' => 'move', 'node_id' => 'n3', 'index' => 0])
            ->assertRedirect();

        $this->assertSame('n3', $this->dashboard->refresh()->layout['tree']['children'][0]['children'][0]['id']);
    }

    public function test_unknown_operation_is_a_validation_error(): void
    {
        $this->patch(route('dashboard.layout.nodes'), ['op' => 'explode', 'node_id' => 'n1'])
            ->assertSessionHasErrors('op');
    }

    public function test_unknown_node_id_is_a_404(): void
    {
        $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'nope'])->assertNotFound();
    }

    public function test_editing_another_organizations_dashboard_is_not_reachable(): void
    {
        $stranger = User::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($stranger);

        $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'n1'])->assertNotFound();

        $this->assertNotNull(NodeOperations::find($this->dashboard->refresh()->layout['tree'], 'n1'));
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
            'dataset_id' => 3,
            'params' => ['agg' => 'sum', 'field' => 'total'],
            'origin' => 'generated',
            'hidden' => false,
            'section' => 'overview',
        ];
    }
}
