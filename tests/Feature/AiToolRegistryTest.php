<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Dataset;
use App\Models\Metric;
use App\Models\Organization;
use App\Models\PipelineRun;
use App\Models\User;
use App\Services\Ai\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AiToolRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_return_only_current_organization_rows(): void
    {
        $organization = $this->organization();
        $this->actingAs($this->user($organization));
        Metric::factory()->count(2)->create(['organization_id' => $organization->id]);
        $other = Organization::factory()->create();
        Metric::factory()->count(3)->create(['organization_id' => $other->id]);

        $result = (new ToolRegistry)->execute('get_metrics', []);

        $this->assertCount(2, $result['metrics']);
    }

    public function test_every_tool_is_scoped_to_current_organization(): void
    {
        $organization = $this->organization();
        $this->actingAs($this->user($organization));
        $other = Organization::factory()->create();

        Metric::factory()->count(2)->create(['organization_id' => $organization->id]);
        Alert::factory()->count(2)->create(['organization_id' => $organization->id]);
        Dataset::factory()->count(2)->create(['organization_id' => $organization->id]);
        PipelineRun::factory()->count(2)->create(['organization_id' => $organization->id]);

        Metric::factory()->count(3)->create(['organization_id' => $other->id]);
        Alert::factory()->count(3)->create(['organization_id' => $other->id]);
        Dataset::factory()->count(3)->create(['organization_id' => $other->id]);
        PipelineRun::factory()->count(3)->create(['organization_id' => $other->id]);

        $registry = new ToolRegistry;

        $this->assertCount(2, $registry->execute('get_metrics', [])['metrics']);
        $this->assertCount(2, $registry->execute('get_alerts', [])['alerts']);
        $this->assertCount(2, $registry->execute('get_datasets', [])['datasets']);
        $this->assertCount(2, $registry->execute('get_pipeline_runs', [])['runs']);
    }

    public function test_unknown_tool_returns_error_without_throwing(): void
    {
        $result = (new ToolRegistry)->execute('drop_everything', []);

        $this->assertArrayHasKey('error', $result);
    }

    public function test_malformed_tool_arguments_do_not_throw(): void
    {
        $organization = $this->organization();
        $this->actingAs($this->user($organization));
        Metric::factory()->create(['organization_id' => $organization->id]);

        $result = (new ToolRegistry)->execute('get_metrics', ['limit' => 'not-a-number']);

        $this->assertArrayHasKey('metrics', $result);
    }

    private function organization(): Organization
    {
        return Organization::factory()->create([
            'name' => 'Test Workspace',
            'slug' => 'test-workspace-'.uniqid(),
        ]);
    }

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }
}
