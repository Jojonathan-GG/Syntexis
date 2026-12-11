<?php

namespace Tests\Feature\Directives;

use App\Models\AiSetting;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;

/**
 * Fixtures for the directive tests: canonical rows plus the derived schema,
 * so a column's role is inferred the same way ingestion would.
 */
trait InteractsWithDirectiveData
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{0: Dataset, 1: Organization}
     */
    protected function datasetWith(array $rows): array
    {
        $organization = Organization::factory()->create();

        $dataset = Dataset::factory()->create([
            'organization_id' => $organization->id,
            'schema_json' => $this->inferSchema($rows),
            'record_count' => count($rows),
        ]);

        foreach ($rows as $row) {
            DataRecord::factory()->create([
                'organization_id' => $organization->id,
                'dataset_id' => $dataset->id,
                'data' => $row,
            ]);
        }

        return [$dataset, $organization];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{name: string, type: string}>
     */
    protected function inferSchema(array $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            foreach (array_keys($row) as $name) {
                $names[(string) $name] = true;
            }
        }

        $schema = [];

        foreach (array_keys($names) as $name) {
            $values = array_filter(array_column($rows, $name), fn (mixed $value): bool => $value !== null && $value !== '');
            $numeric = $values !== [] && count(array_filter($values, 'is_numeric')) === count($values);

            $schema[] = ['name' => (string) $name, 'type' => $numeric ? 'number' : 'string'];
        }

        return $schema;
    }

    protected function configureAi(Organization $organization): AiSetting
    {
        return AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'test-key',
            'base_url' => 'https://api.test/v1',
            'model' => 'test-model',
        ]);
    }

    protected function allowSmallSamples(): void
    {
        config([
            'directives.min_dataset_rows' => 1,
            'directives.min_sample' => 1,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $directives
     * @return array<string, mixed>
     */
    protected function only(array $directives, string $check): array
    {
        $matches = array_values(array_filter(
            $directives,
            fn (array $directive): bool => $directive['check'] === $check,
        ));

        $this->assertCount(1, $matches, "Expected exactly one {$check} directive.");

        return $matches[0];
    }

    /**
     * @param  array<string, array<int, float>>  $marginsBySegment
     * @param  array<string, array<int, int>>  $units
     * @param  array<string, array<int, int>>  $revenue
     * @return array<int, array<string, mixed>>
     */
    protected function rowsForSegment(array $marginsBySegment, array $units = [], array $revenue = []): array
    {
        $rows = [];

        foreach ($marginsBySegment as $segment => $margins) {
            foreach ($margins as $index => $margin) {
                $amount = (float) ($revenue[$segment][$index] ?? 100);
                $row = [
                    'region' => (string) $segment,
                    'revenue_usd' => (string) $amount,
                    'net_profit_usd' => (string) round($amount * $margin, 4),
                ];

                if (isset($units[$segment][$index])) {
                    $row['units_sold'] = (string) $units[$segment][$index];
                }

                $rows[] = $row;
            }
        }

        return $rows;
    }
}
