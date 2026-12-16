<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\ConnectionFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConnectionFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_config_matches_rest_api_type(): void
    {
        $connection = Connection::factory()->create(['type' => 'rest_api']);

        $this->assertArrayHasKey('endpoint', $connection->config);
    }

    public function test_factory_config_matches_sql_types(): void
    {
        foreach (['postgresql', 'mysql'] as $type) {
            $connection = Connection::factory()->{$type}()->create();

            $this->assertSame($type, $connection->type);
            $this->assertArrayHasKey('host', $connection->config, "Config for {$type} must define a host.");
            $this->assertArrayHasKey('database', $connection->config, "Config for {$type} must define a database.");
            $this->assertArrayNotHasKey('endpoint', $connection->config, "Config for {$type} must not use an endpoint.");
        }
    }

    public function test_factory_config_matches_sftp_type(): void
    {
        $connection = Connection::factory()->sftp()->create();

        $this->assertSame('sftp', $connection->type);
        $this->assertArrayHasKey('host', $connection->config);
        $this->assertArrayHasKey('path', $connection->config);
    }

    public function test_factory_config_matches_webhook_type(): void
    {
        $connection = Connection::factory()->webhook()->create();

        $this->assertSame('webhook', $connection->type);
        $this->assertArrayHasKey('secret', $connection->config);
    }

    public function test_factory_config_matches_csv_upload_type(): void
    {
        $connection = Connection::factory()->csvUpload()->create();

        $this->assertSame('csv_upload', $connection->type);
        $this->assertArrayHasKey('path', $connection->config);
        $this->assertArrayHasKey('original_name', $connection->config);

        $stored = ConnectionFile::query()->where('path', $connection->config['path'])->first();
        $this->assertNotNull($stored, 'Factory csv_upload must persist the file contents in the database.');
        $this->assertSame($connection->organization_id, $stored->organization_id);
        $this->assertStringContainsString('id,name,amount,created_at', $stored->contents);
    }

    public function test_default_factory_is_a_valid_rest_api_connection(): void
    {
        $connection = Connection::factory()->make();

        $this->assertSame('rest_api', $connection->type);
        $this->assertArrayHasKey('endpoint', $connection->config);
    }
}
