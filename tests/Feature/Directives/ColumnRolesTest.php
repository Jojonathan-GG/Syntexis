<?php

namespace Tests\Feature\Directives;

use App\Services\Directives\ColumnRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColumnRolesTest extends TestCase
{
    use InteractsWithDirectiveData, RefreshDatabase;

    public function test_it_identifies_measures_dimensions_and_time(): void
    {
        [$dataset] = $this->datasetWith([
            ['date' => '2026-01-02', 'region' => 'EMEA', 'product' => 'A', 'revenue_usd' => '10', 'net_profit_usd' => '1', 'discount_rate' => '0.05', 'units_sold' => '2', 'status' => 'paid'],
            ['date' => '2026-01-03', 'region' => 'AMER', 'product' => 'B', 'revenue_usd' => '20', 'net_profit_usd' => '3', 'discount_rate' => '0.1', 'units_sold' => '4', 'status' => 'canceled'],
        ]);

        $roles = (new ColumnRoles)->detect($dataset);

        $this->assertSame('revenue_usd', $roles['revenue']);
        $this->assertSame('net_profit_usd', $roles['profit']);
        $this->assertSame('discount_rate', $roles['discount']);
        $this->assertSame('units_sold', $roles['quantity']);
        $this->assertSame('date', $roles['time']);
        $this->assertSame('status', $roles['status']);
        $this->assertSame(['product', 'region'], $roles['dimensions']);
    }

    public function test_it_returns_no_dimensions_for_a_single_value_column(): void
    {
        [$dataset] = $this->datasetWith([
            ['channel' => 'web', 'amount' => '5'],
            ['channel' => 'web', 'amount' => '7'],
        ]);

        $this->assertSame([], (new ColumnRoles)->detect($dataset)['dimensions']);
    }

    public function test_it_reports_nothing_recognisable_for_an_unknown_schema(): void
    {
        [$dataset] = $this->datasetWith([
            ['id' => 'a'], ['id' => 'b'],
        ]);

        $roles = (new ColumnRoles)->detect($dataset);

        $this->assertNull($roles['revenue']);
        $this->assertNull($roles['time']);
        $this->assertSame([], $roles['dimensions']);
    }

    public function test_it_recognises_a_measure_that_is_zero_on_most_rows(): void
    {
        $rows = [];

        for ($index = 0; $index < 20; $index++) {
            $rows[] = [
                'region' => $index % 2 === 0 ? 'EMEA' : 'AMER',
                'revenue_usd' => '100',
                'net_profit_usd' => '20',
                'discount_rate' => $index < 2 ? '0.2' : '0',
            ];
        }

        [$dataset] = $this->datasetWith($rows);

        $this->assertSame('discount_rate', (new ColumnRoles)->detect($dataset)['discount']);
    }

    public function test_it_falls_back_to_the_largest_sum_as_revenue(): void
    {
        [$dataset] = $this->datasetWith([
            ['noise' => '1', 'takings' => '100'],
            ['noise' => '2', 'takings' => '200'],
        ]);

        $this->assertSame('takings', (new ColumnRoles)->detect($dataset)['revenue']);
    }
}
