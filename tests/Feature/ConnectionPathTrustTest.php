<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConnectionPathTrustTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $this->organization->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user);
        session(['current_organization_id' => $this->organization->id]);
    }

    private function payload(array $config): array
    {
        return [
            'name' => 'Orders feed',
            'type' => 'csv_upload',
            'status' => 'active',
            'config' => $config,
        ];
    }

    public function test_another_workspaces_upload_path_is_rejected_at_submit(): void
    {
        $other = Organization::factory()->create();
        $foreign = "organizations/{$other->id}/uploads/steal.csv";

        $this->post('/connections', $this->payload(['path' => $foreign]))
            ->assertSessionHasErrors('config.path');

        $this->assertDatabaseCount('connections', 0);
    }

    public function test_an_own_workspace_upload_path_is_accepted(): void
    {
        $path = "organizations/{$this->organization->id}/uploads/ok.csv";
        Storage::disk('local')->put($path, "id\n1\n");

        $this->post('/connections', $this->payload(['path' => $path]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('connections', ['name' => 'Orders feed']);
    }

    public function test_an_absolute_os_path_is_rejected(): void
    {
        $this->post('/connections', $this->payload(['path' => 'C:\\Windows\\win.ini']))
            ->assertSessionHasErrors('config.path');
    }

    public function test_a_legacy_path_is_grandfathered_when_left_unchanged(): void
    {
        $connection = Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'csv_upload',
            'config' => ['path' => 'legacy/orders.csv'],
        ]);

        $this->put("/connections/{$connection->id}", $this->payload(['path' => 'legacy/orders.csv']))
            ->assertSessionHasNoErrors();

        $this->assertSame('legacy/orders.csv', $connection->fresh()->config['path']);
    }

    public function test_a_pipeline_source_path_outside_the_workspace_is_rejected(): void
    {
        $other = Organization::factory()->create();
        $connection = Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'csv_upload',
        ]);

        $this->post('/pipelines', [
            'name' => 'Bad source',
            'connection_id' => $connection->id,
            'dataset_id' => null,
            'schedule' => 'manual',
            'status' => 'active',
            'rows' => 10,
            'mapping_mode' => 'auto',
            'source' => ['path' => "organizations/{$other->id}/uploads/x.csv"],
            'mapping' => [],
        ])->assertSessionHasErrors('source.path');

        $this->assertDatabaseCount('pipelines', 0);
    }
}
