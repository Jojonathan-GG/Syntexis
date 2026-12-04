<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConnectionUploadRemovalTest extends TestCase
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

    private function connectionWith(string $path): Connection
    {
        return Connection::factory()->create([
            'organization_id' => $this->organization->id,
            'type' => 'csv_upload',
            'config' => ['path' => $path, 'original_name' => 'orders.csv'],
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
        Storage::disk('local')->put($old, "id\n1\n");
        Storage::disk('local')->put($new, "id\n2\n");

        $connection = $this->connectionWith($old);

        $this->put("/connections/{$connection->id}", $this->payload($new))->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($new);
    }

    public function test_an_unchanged_file_is_kept(): void
    {
        $path = "organizations/{$this->organization->id}/uploads/keep.csv";
        Storage::disk('local')->put($path, "id\n1\n");

        $connection = $this->connectionWith($path);

        $this->put("/connections/{$connection->id}", $this->payload($path))->assertSessionHasNoErrors();

        Storage::disk('local')->assertExists($path);
    }

    public function test_viewing_the_edit_form_deletes_nothing(): void
    {
        $path = "organizations/{$this->organization->id}/uploads/untouched.csv";
        Storage::disk('local')->put($path, "id\n1\n");

        $connection = $this->connectionWith($path);

        $this->get("/connections/{$connection->id}/edit")->assertOk();

        Storage::disk('local')->assertExists($path);
    }

    public function test_a_legacy_path_is_never_deleted(): void
    {
        $legacy = 'legacy/orders.csv';
        $new = "organizations/{$this->organization->id}/uploads/newer.csv";
        Storage::disk('local')->put($legacy, "id\n1\n");
        Storage::disk('local')->put($new, "id\n2\n");

        $connection = $this->connectionWith($legacy);

        $this->put("/connections/{$connection->id}", $this->payload($new))->assertSessionHasNoErrors();

        Storage::disk('local')->assertExists($legacy);
    }
}
