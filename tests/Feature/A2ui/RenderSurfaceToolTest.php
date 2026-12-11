<?php

namespace Tests\Feature\A2ui;

use App\Models\AiSetting;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\ToolRegistry;
use App\Services\Ai\Tools\RenderSurfaceTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RenderSurfaceToolTest extends TestCase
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

    public function test_render_surface_returns_a_validated_fragment(): void
    {
        $result = (new RenderSurfaceTool)->execute([
            'component' => 'metric',
            'props' => ['label' => 'Revenue'],
            'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $this->dataset->id, 'params' => ['agg' => 'sum', 'field' => 'total']],
        ]);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame('metric', $result['surface']['tree']['children'][0]['component']);
        $this->assertArrayHasKey('bindings', $result['surface']);
        $this->assertArrayHasKey('data', $result['surface']);
    }

    public function test_render_surface_rejects_a_component_outside_the_catalog(): void
    {
        $result = (new RenderSurfaceTool)->execute(['component' => 'iframe', 'props' => []]);

        $this->assertArrayHasKey('error', $result);
        $this->assertArrayNotHasKey('surface', $result);
    }

    public function test_render_surface_rejects_a_system_only_component(): void
    {
        $result = (new RenderSurfaceTool)->execute(['component' => 'unavailable', 'props' => ['reason' => 'x']]);

        $this->assertArrayHasKey('error', $result);
        $this->assertArrayNotHasKey('surface', $result);
    }

    public function test_tool_registry_exposes_render_surface(): void
    {
        $names = array_map(fn (array $definition): string => $definition['function']['name'], (new ToolRegistry)->definitions());

        $this->assertContains('render_surface', $names);
        $this->assertContains('get_metrics', $names);
    }

    public function test_chat_stream_emits_a_surface_event(): void
    {
        $this->configure($this->organization);

        $toolCall = json_encode([
            'index' => 0,
            'id' => 'call_1',
            'type' => 'function',
            'function' => [
                'name' => 'render_surface',
                'arguments' => json_encode([
                    'component' => 'metric',
                    'props' => ['label' => 'Revenue'],
                    'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $this->dataset->id, 'params' => ['agg' => 'sum', 'field' => 'total']],
                ]),
            ],
        ]);

        Http::fake([
            '*' => Http::sequence()
                ->push("data: {\"choices\":[{\"delta\":{\"tool_calls\":[{$toolCall}]}}]}\n\ndata: [DONE]\n\n", 200)
                ->push("data: {\"choices\":[{\"delta\":{\"content\":\"Here it is.\"}}]}\n\ndata: [DONE]\n\n", 200),
        ]);

        $response = $this->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'show revenue']]]);

        $body = $response->streamedContent();

        $this->assertStringContainsString('event: surface', $body);
        $this->assertStringContainsString('event: token', $body);
        $this->assertStringContainsString('"component":"metric"', $body);
    }

    private function configure(Organization $organization): void
    {
        AiSetting::create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'sk-test',
            'base_url' => 'https://api.example.com/v1',
            'model' => 'test-model',
        ]);
    }

    public function test_render_surface_still_returns_its_surface(): void
    {
        $result = (new RenderSurfaceTool)->execute(['component' => 'metric', 'props' => ['label' => 'X']]);

        $this->assertTrue($result['rendered']);
        $this->assertSame([], $result['result']);
        $this->assertArrayHasKey('surface', $result);
    }
}
