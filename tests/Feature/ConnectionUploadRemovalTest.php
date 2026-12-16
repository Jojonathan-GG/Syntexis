<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\ConnectionFile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConnectionUploadRemovalTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $this->organization->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user);
        session(['current_organization_id' => $this->organization->id]);
    }

    private function connectionWith(string $path): Connection
    {
        return Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'csv_upload',
            'config' => ['path' => $path, 'original_name' => 'orders.csv'],
        ]);
    }

    private function storeFile(string $path, string $contents): void
    {
        ConnectionFile::create([
            'organization_id' => $this->organization->id,
            'path' => $path,
            'contents' => $contents,
        ]);
    }

    private function payload(string $path): array
    {
        return [
            'name' => 'Orders feed',
            'type' => 'csv_upload',
            'status' => 'active',
            'config' => ['path' => $path],
        ];
    }

    public function test_replacing_the_file_deletes_the_previous_upload(): void
    {
        $old = "organizations/{$this->organization->id}/uploads/old.csv";
        $new = "organizations/{$this->organization->id}/uploads/new.csv";
        $this->storeFile($old, "id\n1\n");
        $this->storeFile($new, "id\n2\n");

        $connection = $this->connectionWith($old);

        $this->put("/connections/{$connection->id}", $this->payload($new))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('connection_files', ['path' => $old]);
        $this->assertDatabaseHas('connection_files', ['path' => $new]);
    }

    public function test_an_unchanged_file_is_kept(): void
    {
        $path = "organizations/{$this->organization->id}/uploads/keep.csv";
        $this->storeFile($path, "id\n1\n");

        $connection = $this->connectionWith($path);

        $this->put("/connections/{$connection->id}", $this->payload($path))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('connection_files', ['path' => $path]);
    }

    public function test_viewing_the_edit_form_deletes_nothing(): void
    {
        $path = "organizations/{$this->organization->id}/uploads/untouched.csv";
        $this->storeFile($path, "id\n1\n");

        $connection = $this->connectionWith($path);

        $this->get("/connections/{$connection->id}/edit")->assertOk();

        $this->assertDatabaseHas('connection_files', ['path' => $path]);
    }

    public function test_a_legacy_path_is_never_deleted(): void
    {
        $legacy = 'legacy/orders.csv';
        $new = "organizations/{$this->organization->id}/uploads/newer.csv";
        $this->storeFile($legacy, "id\n1\n");
        $this->storeFile($new, "id\n2\n");

        $connection = $this->connectionWith($legacy);

        $this->put("/connections/{$connection->id}", $this->payload($new))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('connection_files', ['path' => $legacy]);
    }
}
