<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlanLimitTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['plan' => 'free']);
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'role' => 'admin']);
        $this->actingAs($user);
        session(['current_organization_id' => $this->organization->id]);
    }

    public function test_a_free_org_cannot_create_a_third_connection(): void
    {
        Connection::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $this->post('/connections', [
            'name' => 'Third',
            'type' => 'rest_api',
            'status' => 'active',
            'config' => [],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(2, Connection::where('organization_id', $this->organization->id)->count());
    }

    public function test_a_free_org_cannot_create_a_second_pipeline(): void
    {
        $connection = Connection::factory()->create(['organization_id' => $this->organization->id]);
        Pipeline::factory()->create(['organization_id' => $this->organization->id]);

        $this->post('/pipelines', [
            'name' => 'Second',
            'connection_id' => $connection->id,
            'dataset_id' => null,
            'schedule' => 'manual',
            'status' => 'active',
            'rows' => 100,
            'mapping_mode' => 'auto',
            'source' => [],
            'mapping' => [],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(1, Pipeline::where('organization_id', $this->organization->id)->count());
    }

    public function test_a_free_org_cannot_dispatch_a_run_past_the_monthly_quota(): void
    {
        Queue::fake();

        $pipeline = Pipeline::factory()->create([
            'organization_id' => $this->organization->id,
            'status' => 'active',
        ]);

        PipelineRun::factory()->count(20)->create([
            'organization_id' => $this->organization->id,
            'pipeline_id' => $pipeline->id,
            'started_at' => now()->startOfMonth()->addDay(),
        ]);

        $this->post(route('pipelines.run', $pipeline))
            ->assertRedirect()
            ->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_an_internal_org_is_never_blocked(): void
    {
        $internal = Organization::factory()->internal()->create();
        $user = User::factory()->create(['organization_id' => $internal->id, 'role' => 'admin']);
        $this->actingAs($user);
        session(['current_organization_id' => $internal->id]);

        Connection::factory()->count(5)->create(['organization_id' => $internal->id]);

        $this->post('/connections', [
            'name' => 'Sixth',
            'type' => 'rest_api',
            'status' => 'active',
            'config' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame(6, Connection::where('organization_id', $internal->id)->count());
    }
}
