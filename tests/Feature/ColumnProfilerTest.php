<?php

namespace Tests\Feature;

use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dashboard\ColumnProfiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ColumnProfilerTest extends TestCase
{
    use RefreshDatabase;

    private function userFor(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }

    private function datasetFor(Organization $organization, array $schema): Dataset
    {
        return Dataset::factory()->create([
            'organization_id' => $organization->id,
            'schema_json' => $schema,
        ]);
    }

    public function test_profiles_numeric_categorical_and_timestamp_columns(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        $dataset = $this->datasetFor($organization, [
            ['name' => 'amount', 'type' => 'number'],
            ['name' => 'region', 'type' => 'string'],
            ['name' => 'created_at', 'type' => 'string'],
            ['name' => 'status', 'type' => 'string'],
        ]);

        $regions = ['EMEA', 'AMER', 'APAC'];

        foreach (range(1, 10) as $index) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'data' => [
                    'amount' => $index * 100,
                    'region' => $regions[$index % 3],
                    'created_at' => sprintf('2026-11-%02dT10:00:00Z', $index),
                    'status' => 'ok'.$index,
                ],
            ]);
        }

        $profile = (new ColumnProfiler)->profile($dataset);

        $this->assertGreaterThanOrEqual(5, $profile['amount']['cardinality']);
        $this->assertFalse($profile['amount']['timestamp_like']);
        $this->assertSame(3, $profile['region']['cardinality']);
        $this->assertCount(3, $profile['region']['distinct']);
        $this->assertTrue($profile['created_at']['timestamp_like']);
        $this->assertFalse($profile['status']['timestamp_like']);
    }

    public function test_handles_empty_dataset_without_error(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        $dataset = $this->datasetFor($organization, [
            ['name' => 'amount', 'type' => 'number'],
            ['name' => 'region', 'type' => 'string'],
        ]);

        $profile = (new ColumnProfiler)->profile($dataset);

        $this->assertSame(0, $profile['amount']['cardinality']);
        $this->assertSame(0.0, $profile['amount']['null_rate']);
        $this->assertFalse($profile['amount']['timestamp_like']);
        $this->assertSame(0, $profile['region']['cardinality']);
    }

    public function test_handles_all_null_column(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->userFor($organization));

        $dataset = $this->datasetFor($organization, [
            ['name' => 'note', 'type' => 'string'],
        ]);

        DataRecord::factory()->create([
            'organization_id' => $organization->id,
            'dataset_id' => $dataset->id,
            'data' => ['note' => null],
        ]);

        $profile = (new ColumnProfiler)->profile($dataset);

        $this->assertSame(1.0, $profile['note']['null_rate']);
        $this->assertFalse($profile['note']['timestamp_like']);
    }
}
