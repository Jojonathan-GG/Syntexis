<?php

namespace Tests\Feature;

use App\Models\ConnectionFile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ConnectionUploadTest extends TestCase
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

    private function csv(string $contents, string $name = 'orders.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function uploadCsvRaw(UploadedFile $file)
    {
        return $this->withHeaders(['Accept' => 'application/json'])
            ->post('/connections/uploads', ['file' => $file]);
    }

    public function test_uploading_a_csv_returns_parsed_metadata_and_stores_it_in_the_workspace(): void
    {
        $response = $this->post('/connections/uploads', [
            'file' => $this->csv("id,sku,total\n1,A,10\n2,B,20\n3,C,30\n"),
        ]);

        $response->assertOk()
            ->assertJsonPath('rows', 3)
            ->assertJsonPath('columns', ['id', 'sku', 'total'])
            ->assertJsonPath('original_name', 'orders.csv');

        $path = $response->json('path');

        $this->assertStringStartsWith("organizations/{$this->organization->id}/uploads/", $path);

        $stored = ConnectionFile::query()->where('path', $path)->first();
        $this->assertNotNull($stored);
        $this->assertSame($this->organization->id, $stored->organization_id);
        $this->assertStringContainsString('1,A,10', $stored->contents);
    }

    public function test_a_header_with_no_data_rows_is_rejected_and_not_stored(): void
    {
        $this->post('/connections/uploads', [
            'file' => $this->csv("id,sku,total\n"),
        ])->assertStatus(422)->assertJsonPath('message', 'That file has a header but no data rows.');

        $this->assertDatabaseCount('connection_files', 0);
    }

    public function test_a_file_without_a_header_is_rejected(): void
    {
        $this->post('/connections/uploads', [
            'file' => $this->csv("1,2,3\n"),
        ])->assertStatus(422);
    }

    public function test_a_binary_file_is_rejected(): void
    {
        $this->uploadCsvRaw(UploadedFile::fake()->create('malware.exe', 10, 'application/octet-stream'))->assertStatus(422);
    }

    public function test_an_oversized_file_is_rejected(): void
    {
        $this->uploadCsvRaw(UploadedFile::fake()->create('big.csv', 11000, 'text/csv'))->assertStatus(422);
    }

    public function test_deleting_an_owned_upload_removes_the_file(): void
    {
        $path = $this->post('/connections/uploads', [
            'file' => $this->csv("id\n1\n"),
        ])->json('path');

        $this->delete('/connections/uploads', ['path' => $path])->assertNoContent();

        $this->assertDatabaseMissing('connection_files', ['path' => $path]);
    }

    public function test_traversal_paths_are_refused_silently(): void
    {
        ConnectionFile::create([
            'organization_id' => $this->organization->id,
            'path' => 'organizations/keep.txt',
            'contents' => 'x',
        ]);

        $this->delete('/connections/uploads', ['path' => 'organizations/../organizations/keep.txt'])
            ->assertNoContent();

        $this->assertDatabaseHas('connection_files', ['path' => 'organizations/keep.txt']);
    }

    public function test_another_workspaces_upload_cannot_be_deleted(): void
    {
        $other = Organization::factory()->create();
        $otherPath = "organizations/{$other->id}/uploads/secret.csv";
        ConnectionFile::create([
            'organization_id' => $other->id,
            'path' => $otherPath,
            'contents' => "id\n1\n",
        ]);

        $this->delete('/connections/uploads', ['path' => $otherPath])->assertNoContent();

        $this->assertDatabaseHas('connection_files', ['path' => $otherPath]);
    }

    public function test_uploads_are_throttled(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->post('/connections/uploads', [
                'file' => $this->csv("id\n1\n", "orders-{$attempt}.csv"),
            ])->assertOk();
        }

        $this->post('/connections/uploads', [
            'file' => $this->csv("id\n1\n", 'orders-final.csv'),
        ])->assertStatus(429);
    }
}
