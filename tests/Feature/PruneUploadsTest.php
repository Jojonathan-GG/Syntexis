<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Organization;
use App\Models\Pipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneUploadsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->organization = Organization::factory()->create();
        $this->directory = "organizations/{$this->organization->id}/uploads";
    }

    private function age(string $path, int $hours): void
    {
        touch(Storage::disk('local')->path($path), now()->subHours($hours)->getTimestamp());
    }

    public function test_an_unreferenced_old_upload_is_deleted(): void
    {
        $path = "{$this->directory}/orphan.csv";
        Storage::disk('local')->put($path, "id\n1\n");
        $this->age($path, 25);

        $this->artisan('uploads:prune')->assertSuccessful();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_an_upload_referenced_by_a_connection_survives(): void
    {
        $path = "{$this->directory}/kept.csv";
        Storage::disk('local')->put($path, "id\n1\n");
        $this->age($path, 25);

        Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'csv_upload',
            'config' => ['path' => $path],
        ]);

        $this->artisan('uploads:prune')->assertSuccessful();

        Storage::disk('local')->assertExists($path);
    }

    public function test_an_upload_referenced_only_by_a_pipeline_survives(): void
    {
        $path = "{$this->directory}/pipeline-pinned.csv";
        Storage::disk('local')->put($path, "id\n1\n");
        $this->age($path, 25);

        $connection = Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'csv_upload',
        ]);

        Pipeline::factory()->create([
            'organization_id' => $this->organization->id,
            'connection_id' => $connection->id,
            'config' => ['source' => ['path' => $path]],
        ]);

        $this->artisan('uploads:prune')->assertSuccessful();

        Storage::disk('local')->assertExists($path);
    }

    public function test_a_fresh_unreferenced_upload_survives(): void
    {
        $path = "{$this->directory}/fresh.csv";
        Storage::disk('local')->put($path, "id\n1\n");

        $this->artisan('uploads:prune')->assertSuccessful();

        Storage::disk('local')->assertExists($path);
    }
}
