<?php

namespace Tests\Feature\A2ui;

use App\Models\Dataset;
use App\Models\Directive;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\ToolRegistry;
use App\Services\Ai\Tools\GetDirectivesTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GetDirectivesToolTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Dataset $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->actingAs($user);
        session(['current_organization_id' => $this->organization->id]);

        $this->dataset = Dataset::factory()->create(['organization_id' => $this->organization->id]);
    }

    public function test_it_returns_a_surface_with_one_section_per_directive(): void
    {
        $this->directives(2);

        $result = (new GetDirectivesTool)->execute([]);

        $this->assertSame('container', $result['surface']['tree']['component']);
        $this->assertCount(2, $result['surface']['tree']['children']);
        $this->assertSame([], $result['surface']['bindings']);
        $this->assertSame('section', $result['surface']['tree']['children'][0]['component']);
    }

    public function test_it_returns_a_compact_payload_before_the_surface(): void
    {
        $this->directives(1, ['action' => 'pricing']);

        $result = (new GetDirectivesTool)->execute([]);

        $this->assertSame(['result', 'surface', 'rendered'], array_keys($result));
        $this->assertSame('pricing', $result['result']['directives'][0]['action']);
        $this->assertArrayHasKey('title', $result['result']['directives'][0]);
        $this->assertArrayHasKey('evidence', $result['result']['directives'][0]);
    }

    public function test_it_caps_and_filters_by_dataset(): void
    {
        $this->directives(3);
        $other = Dataset::factory()->create(['organization_id' => $this->organization->id]);
        Directive::factory()->count(2)->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $other->id,
        ]);

        $result = (new GetDirectivesTool)->execute(['dataset_id' => $this->dataset->id, 'limit' => 5]);

        $this->assertCount(3, $result['result']['directives']);
        $this->assertCount(3, $result['surface']['tree']['children']);
    }

    public function test_it_reports_an_empty_workspace_without_erroring(): void
    {
        $result = (new GetDirectivesTool)->execute([]);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame([], $result['result']['directives']);
        $this->assertSame([], $result['surface']['tree']['children']);
    }

    public function test_the_tool_is_registered_with_the_copilot(): void
    {
        $names = array_map(fn (array $definition): string => $definition['function']['name'], (new ToolRegistry)->definitions());

        $this->assertContains('get_directives', $names);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function directives(int $count, array $attributes = []): void
    {
        Directive::factory()->count($count)->create([
            'organization_id' => $this->organization->id,
            'dataset_id' => $this->dataset->id,
            'status' => 'new',
            ...$attributes,
        ]);
    }
}
