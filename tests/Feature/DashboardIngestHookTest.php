<?php

namespace Tests\Feature;

use App\Jobs\RunPipeline;
use App\Models\Connection;
use App\Models\Dashboard;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardIngestHookTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_ingest_generates_the_dashboard(): void
    {
        Http::fake(['https://api.test/orders' => Http::response([
            ['id' => 1, 'amount' => 100],
            ['id' => 2, 'amount' => 200],
        ])]);
        [$organization, $pipeline] = $this->pipelineFor('rest_api', ['endpoint' => 'https://api.test/orders']);

        (new RunPipeline($pipeline->id, $organization->id))->handle();

        $dashboard = Dashboard::centralFor($organization->id);
        $this->assertNotNull($dashboard);
        $this->assertSame('draft', $dashboard->status);
        $this->assertNotEmpty($dashboard->widgets());
    }

    public function test_failing_ingest_does_not_generate_a_dashboard(): void
    {
        [$organization, $pipeline] = $this->pipelineFor('sftp', ['host' => 'files.test']);

        (new RunPipeline($pipeline->id, $organization->id))->handle();

        $this->assertDatabaseMissing('dashboards', [
            'organization_id' => $organization->id,
            'scope' => 'central',
        ]);
    }

    public function test_regenerate_command_runs_for_organization(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        Dataset::factory()->create([
            'organization_id' => $organization->id,
            'record_count' => 0,
        ]);

        $this->artisan('dashboard:regenerate', ['--organization' => $organization->id])
            ->assertExitCode(0);

        $this->assertNotNull(Dashboard::centralFor($organization->id));
    }

    /** @return array{Organization, Pipeline} */
    private function pipelineFor(string $connectionType, array $connectionConfig): array
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));
        $connection = Connection::factory()->create([
            'organization_id' => $organization->id,
            'type' => $connectionType,
            'config' => $connectionConfig,
        ]);
        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'connection_id' => $connection->id,
            'record_count' => 0,
            'schema_json' => null,
        ]);
        $pipeline = Pipeline::factory()->create([
            'organization_id' => $organization->id,
            'connection_id' => $connection->id,
            'dataset_id' => $dataset->id,
            'config' => ['rows' => 10],
        ]);

        return [$organization, $pipeline];
    }

    private function userFor(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }
}
