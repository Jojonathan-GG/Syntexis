<?php

namespace Tests\Feature\Directives;

use App\Models\AiSetting;
use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use Illuminate\Support\Carbon;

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

    /**
     * @param  array<int, int>  $units  oldest first
     * @return array<int, array<string, mixed>>
     */
    protected function datedRows(array $units): array
    {
        $rows = [];

        foreach ($units as $index => $unit) {
            $rows[] = [
                'region' => $index % 2 === 0 ? 'EMEA' : 'AMER',
                'date' => Carbon::parse('2026-01-01')->addDays($index)->toDateString(),
                'units_sold' => (string) $unit,
                'revenue_usd' => '100',
                'net_profit_usd' => '2',
            ];
        }

        return $rows;
    }

    /**
     * Forty rows that trigger margin gap, concentration, status mix, trend and
     * slow-moving stock at once: EMEA (32 rows, thin margin) outweighs AMER
     * (8 rows, fat margin), every fifth row is canceled, and units halve.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function problemRows(): array
    {
        $rows = [];

        for ($index = 0; $index < 40; $index++) {
            $amer = $index % 5 === 0;

            $rows[] = [
                'region' => $amer ? 'AMER' : 'EMEA',
                'date' => Carbon::parse('2026-01-01')->addDays($index)->toDateString(),
                'units_sold' => $index >= 20 ? '5' : '12',
                'revenue_usd' => '100',
                'net_profit_usd' => $amer ? '40' : '2',
                'status' => $amer ? 'canceled' : 'paid',
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function retailRows(): array
    {
        return [
            ['date' => '2026-01-02', 'region' => 'EMEA', 'product' => 'Starter CRM', 'revenue_usd' => '100', 'net_profit_usd' => '2', 'units_sold' => '9', 'discount_rate' => '0.05', 'status' => 'paid'],
            ['date' => '2026-01-03', 'region' => 'EMEA', 'product' => 'Growth Pack', 'revenue_usd' => '200', 'net_profit_usd' => '4', 'units_sold' => '4', 'discount_rate' => '0.02', 'status' => 'paid'],
            ['date' => '2026-01-04', 'region' => 'AMER', 'product' => 'Starter CRM', 'revenue_usd' => '300', 'net_profit_usd' => '90', 'units_sold' => '12', 'discount_rate' => '0.01', 'status' => 'paid'],
            ['date' => '2026-01-05', 'region' => 'AMER', 'product' => 'Growth Pack', 'revenue_usd' => '400', 'net_profit_usd' => '120', 'units_sold' => '15', 'discount_rate' => '0.03', 'status' => 'canceled'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function retailRowsWithoutDate(): array
    {
        return array_map(function (array $row): array {
            unset($row['date']);

            return $row;
        }, $this->retailRows());
    }
}
