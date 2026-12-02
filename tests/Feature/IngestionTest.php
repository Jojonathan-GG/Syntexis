<?php

namespace Tests\Feature;

use App\Jobs\RunPipeline;
use App\Models\Connection;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Models\User;
use App\Services\Ingestion\ConnectorManager;
use App\Services\Ingestion\CsvFileConnector;
use App\Services\Ingestion\IngestionException;
use App\Services\Ingestion\RestApiConnector;
use App\Services\Ingestion\SchemaInferrer;
use App\Services\Ingestion\SourceConnector;
use App\Services\Ingestion\SqlConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IngestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_connector_manager_resolves_supported_types(): void
    {
        $manager = new ConnectorManager;

        foreach (['rest_api', 'csv_upload', 'postgresql', 'mysql'] as $type) {
            $this->assertInstanceOf(SourceConnector::class, $manager->for($type));
        }
    }

    public function test_connector_manager_rejects_unimplemented_types(): void
    {
        $this->expectException(IngestionException::class);
        $this->expectExceptionMessage("'sftp'");

        (new ConnectorManager)->for('sftp');
    }

    public function test_schema_inferrer_maps_value_types(): void
    {
        $schema = (new SchemaInferrer)->fromRow([
            'name' => 'Ada',
            'age' => 36,
            'score' => 9.5,
            'active' => true,
            'meta' => ['a' => 1],
        ]);

        $this->assertSame([
            ['name' => 'name', 'type' => 'string'],
            ['name' => 'age', 'type' => 'number'],
            ['name' => 'score', 'type' => 'number'],
            ['name' => 'active', 'type' => 'boolean'],
            ['name' => 'meta', 'type' => 'json'],
        ], $schema);
    }

    public function test_rest_api_connector_reads_a_top_level_list(): void
    {
        Http::fake(['https://api.test/orders' => Http::response([
            ['id' => 1, 'customer' => 'Acme'],
            ['id' => 2, 'customer' => 'Globex'],
        ])]);

        $connection = $this->connection('rest_api', ['endpoint' => 'https://api.test/orders']);

        $rows = iterator_to_array((new RestApiConnector)->extract($connection, [], 10));

        $this->assertCount(2, $rows);
        $this->assertSame('1', $rows[0]['external_id']);
        $this->assertSame('Acme', $rows[0]['data']['customer']);
    }

    public function test_rest_api_connector_reads_a_wrapped_list_via_json_path(): void
    {
        Http::fake(['https://api.test/orders' => Http::response([
            'data' => [
                ['id' => 7, 'customer' => 'Initech'],
            ],
        ])]);

        $connection = $this->connection('rest_api', ['endpoint' => 'https://api.test/orders']);

        $rows = iterator_to_array((new RestApiConnector)->extract($connection, ['json_path' => 'data'], 10));

        $this->assertCount(1, $rows);
        $this->assertSame('Initech', $rows[0]['data']['customer']);
    }

    public function test_rest_api_connector_skips_scalar_entries(): void
    {
        Http::fake(['https://api.test/orders' => Http::response([
            'items' => ['not-a-record', ['id' => 3, 'customer' => 'Umbrella']],
        ])]);

        $connection = $this->connection('rest_api', ['endpoint' => 'https://api.test/orders']);

        $rows = iterator_to_array((new RestApiConnector)->extract($connection, [], 10));

        $this->assertCount(1, $rows);
        $this->assertSame('Umbrella', $rows[0]['data']['customer']);
    }

    public function test_rest_api_connector_requires_an_endpoint(): void
    {
        $this->expectException(IngestionException::class);
        $this->expectExceptionMessage('endpoint');

        (new RestApiConnector)->extract($this->connection('rest_api', []), [], 10)->valid() ?: null;
    }

    public function test_csv_connector_reads_header_keyed_rows(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('imports/orders.csv', "\xEF\xBB\xBFid,customer,amount\n1,Acme,10\n\n2,Globex,20\n");

        $connection = $this->connection('csv_upload', ['path' => 'imports/orders.csv']);

        $rows = iterator_to_array((new CsvFileConnector)->extract($connection, [], 10));

        $this->assertCount(2, $rows);
        $this->assertSame('Acme', $rows[0]['data']['customer']);
        $this->assertSame('Globex', $rows[1]['data']['customer']);
        $this->assertSame('2', $rows[1]['external_id']);
    }

    public function test_csv_connector_requires_an_existing_file(): void
    {
        Storage::fake('local');

        $this->expectException(IngestionException::class);
        $this->expectExceptionMessage('not found');

        (new CsvFileConnector)->extract($this->connection('csv_upload', ['path' => 'missing.csv']), [], 10)->valid() ?: null;
    }

    public function test_sql_connector_rejects_non_select_queries(): void
    {
        $this->expectException(IngestionException::class);
        $this->expectExceptionMessage('SELECT');

        (new SqlConnector)->extract(
            $this->connection('postgresql', ['host' => 'db.test', 'database' => 'app']),
            ['query' => 'DELETE FROM users'],
            10,
        )->valid() ?: null;
    }

    public function test_sql_connector_rejects_invalid_table_names(): void
    {
        $this->expectException(IngestionException::class);
        $this->expectExceptionMessage('table');

        (new SqlConnector)->extract(
            $this->connection('postgresql', ['host' => 'db.test', 'database' => 'app']),
            ['table' => 'users; drop table users'],
            10,
        )->valid() ?: null;
    }

    public function test_sql_connector_requires_host_and_database(): void
    {
        $this->expectException(IngestionException::class);
        $this->expectExceptionMessage('host');

        (new SqlConnector)->extract($this->connection('postgresql', []), ['table' => 'orders'], 10)->valid() ?: null;
    }

    public function test_running_a_pipeline_ingests_real_rest_records(): void
    {
        Http::fake(['https://api.test/orders' => Http::response(['data' => [
            ['id' => 1, 'customer' => 'Acme', 'amount' => 120],
            ['id' => 2, 'customer' => 'Globex', 'amount' => 300],
        ]])]);

        [$organization, $connection, $dataset, $pipeline] = $this->pipelineFor('rest_api', ['endpoint' => 'https://api.test/orders'], [
            'rows' => 2,
            'source' => ['json_path' => 'data'],
        ]);

        (new RunPipeline($pipeline->id, $organization->id))->handle();

        $this->assertDatabaseCount('data_records', 2);
        $this->assertDatabaseHas('datasets', ['id' => $dataset->id, 'record_count' => 2]);

        $run = PipelineRun::where('pipeline_id', $pipeline->id)->latest('id')->firstOrFail();
        $this->assertSame('success', $run->status);
        $this->assertSame(2, $run->rows_processed);

        $this->assertSame(
            ['id', 'customer', 'amount'],
            array_column($dataset->fresh()->schema_json, 'name'),
        );
    }

    public function test_running_a_pipeline_with_an_empty_source_leaves_the_dataset_empty(): void
    {
        Http::fake(['https://api.test/orders' => Http::response(['data' => []])]);

        [$organization, $connection, $dataset, $pipeline] = $this->pipelineFor('rest_api', ['endpoint' => 'https://api.test/orders'], [
            'rows' => 10,
            'source' => ['json_path' => 'data'],
        ]);

        (new RunPipeline($pipeline->id, $organization->id))->handle();

        $this->assertDatabaseCount('data_records', 0);

        $run = PipelineRun::where('pipeline_id', $pipeline->id)->latest('id')->firstOrFail();
        $this->assertSame('success', $run->status);
        $this->assertSame(0, $run->rows_processed);
        $this->assertSame(0, $dataset->fresh()->record_count);
    }

    public function test_running_a_pipeline_with_an_unsupported_connector_records_a_failure(): void
    {
        [$organization, $connection, $dataset, $pipeline] = $this->pipelineFor('sftp', ['host' => 'files.test'], [
            'rows' => 10,
        ]);

        (new RunPipeline($pipeline->id, $organization->id))->handle();

        $this->assertDatabaseCount('data_records', 0);

        $run = PipelineRun::where('pipeline_id', $pipeline->id)->latest('id')->firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('not implemented', (string) $run->error);
    }

    public function test_running_a_pipeline_applies_custom_field_mapping(): void
    {
        Http::fake(['https://api.test/orders' => Http::response([
            ['id' => 1, 'customer_name' => 'Acme', 'amount' => 120],
        ])]);

        [$organization, $connection, $dataset, $pipeline] = $this->pipelineFor('rest_api', ['endpoint' => 'https://api.test/orders'], [
            'rows' => 10,
            'mapping_mode' => 'custom',
            'mapping' => ['customer' => 'customer_name', 'total' => 'amount'],
        ]);

        (new RunPipeline($pipeline->id, $organization->id))->handle();

        $record = DataRecord::withoutGlobalScopes()->firstOrFail();

        $this->assertSame(['customer' => 'Acme', 'total' => 120], $record->data);
    }

    public function test_pipeline_store_persists_source_and_mapping_config(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);
        $connection = Connection::factory()->create(['organization_id' => $organization->id, 'type' => 'rest_api']);

        $this->actingAs($user)->post(route('pipelines.store'), [
            'name' => 'Orders API',
            'connection_id' => $connection->id,
            'dataset_id' => null,
            'schedule' => 'manual',
            'status' => 'active',
            'rows' => 50,
            'mapping_mode' => 'custom',
            'source' => ['json_path' => 'data', 'endpoint' => 'https://api.test/orders'],
            'mapping' => ['customer' => 'customer_name'],
        ])->assertRedirect(route('pipelines.index'));

        $pipeline = Pipeline::where('name', 'Orders API')->firstOrFail();

        $this->assertSame(['json_path' => 'data', 'endpoint' => 'https://api.test/orders'], $pipeline->config['source']);
        $this->assertSame(['customer' => 'customer_name'], $pipeline->config['mapping']);
        $this->assertSame(50, $pipeline->config['rows']);
    }

    public function test_pipeline_create_page_exposes_source_fields(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);
        Connection::factory()->create(['organization_id' => $organization->id, 'type' => 'rest_api']);

        $this->actingAs($user)->get(route('pipelines.create'))
            ->assertInertia(fn ($page) => $page
                ->component('Pipelines/Create')
                ->has('sourceFields.rest_api')
                ->has('sourceFields.csv_upload')
            );
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     * @param  array<string, mixed>  $pipelineConfig
     * @return array{0: Organization, 1: Connection, 2: Dataset, 3: Pipeline}
     */
    private function pipelineFor(string $type, array $connectionConfig, array $pipelineConfig): array
    {
        $organization = $this->organization();
        $connection = Connection::factory()->create([
            'organization_id' => $organization->id,
            'type' => $type,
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
            'status' => 'active',
            'config' => array_merge(['rows' => 250, 'mapping_mode' => 'auto'], $pipelineConfig),
        ]);

        return [$organization, $connection, $dataset, $pipeline];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function connection(string $type, array $config): Connection
    {
        return Connection::factory()->create([
            'organization_id' => $this->organization()->id,
            'type' => $type,
            'config' => $config,
        ]);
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
