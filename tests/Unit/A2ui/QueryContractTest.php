<?php

namespace Tests\Unit\A2ui;

use App\Services\A2ui\Catalog;
use App\Services\A2ui\Data\QueryContract;
use App\Services\A2ui\Data\QueryRegistry;
use Tests\TestCase;

class QueryContractTest extends TestCase
{
    public function test_every_registered_query_declares_its_parameters(): void
    {
        foreach ((new QueryRegistry(1))->names() as $name) {
            $this->assertArrayHasKey($name, QueryContract::forClient(), $name);
        }
    }

    public function test_the_declared_time_series_axes_are_the_ones_the_query_reads(): void
    {
        $params = QueryContract::forClient()['time_series'];

        $this->assertArrayHasKey('x', $params);
        $this->assertArrayHasKey('y', $params);
        $this->assertTrue($params['x']['required']);
        $this->assertTrue($params['y']['required']);
    }

    public function test_a_field_and_value_binding_resolves_to_the_axis_names(): void
    {
        $normalized = QueryContract::normalize('time_series', [
            'kind' => 'line',
            'field' => 'date',
            'agg' => 'sum',
            'value' => 'revenue_usd',
        ]);

        $this->assertSame('date', $normalized['x']);
        $this->assertSame('revenue_usd', $normalized['y']);
        $this->assertSame('sum', $normalized['agg']);
    }

    public function test_canonical_parameters_are_never_overwritten_by_an_alias(): void
    {
        $normalized = QueryContract::normalize('time_series', [
            'x' => 'date',
            'field' => 'other_date',
            'y' => 'revenue_usd',
            'value' => 'other_revenue',
        ]);

        $this->assertSame('date', $normalized['x']);
        $this->assertSame('revenue_usd', $normalized['y']);
    }

    public function test_a_top_n_group_named_field_resolves_to_the_grouping_column(): void
    {
        $normalized = QueryContract::normalize('top_n', [
            'field' => 'product',
            'value' => 'revenue_usd',
            'agg' => 'sum',
            'n' => 10,
        ]);

        $this->assertSame('product', $normalized['group_by']);
        $this->assertSame('revenue_usd', $normalized['field']);
    }

    public function test_normalizing_is_idempotent(): void
    {
        $params = ['x' => 'date', 'y' => 'revenue_usd', 'agg' => 'sum'];

        $this->assertSame($params, QueryContract::normalize('time_series', $params));
    }

    public function test_an_unknown_query_passes_its_parameters_through(): void
    {
        $params = ['field' => 'total'];

        $this->assertSame($params, QueryContract::normalize('retired_query', $params));
    }

    public function test_the_curator_sees_the_query_parameters_in_the_catalog(): void
    {
        $this->assertArrayHasKey('time_series', Catalog::forClient()['queries']);
    }

    public function test_breakdown_declares_a_group_and_a_measure_parameter(): void
    {
        $params = QueryContract::forClient()['breakdown'];

        $this->assertArrayHasKey('field', $params);
        $this->assertArrayHasKey('value', $params);
        $this->assertArrayHasKey('agg', $params);
    }
}
