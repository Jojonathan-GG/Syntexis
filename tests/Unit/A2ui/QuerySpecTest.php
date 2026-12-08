<?php

namespace Tests\Unit\A2ui;

use App\Services\A2ui\Data\QuerySpec;
use Tests\TestCase;

class QuerySpecTest extends TestCase
{
    public function test_key_is_stable_and_param_order_independent(): void
    {
        $a = new QuerySpec('stat_aggregate', 3, ['agg' => 'sum', 'field' => 'total']);
        $b = new QuerySpec('stat_aggregate', 3, ['field' => 'total', 'agg' => 'sum']);

        $this->assertSame($a->key(), $b->key());
        $this->assertStringStartsWith('stat_aggregate:3:', $a->key());
    }

    public function test_key_differs_by_dataset_and_params(): void
    {
        $this->assertNotSame(
            (new QuerySpec('stat_aggregate', 3, ['field' => 'total']))->key(),
            (new QuerySpec('stat_aggregate', 4, ['field' => 'total']))->key(),
        );

        $this->assertNotSame(
            (new QuerySpec('stat_aggregate', 3, ['field' => 'total']))->key(),
            (new QuerySpec('stat_aggregate', 3, ['field' => 'other']))->key(),
        );
    }

    public function test_a_null_dataset_uses_zero_in_the_key(): void
    {
        $this->assertStringStartsWith('pipeline_stats:0:', (new QuerySpec('pipeline_stats', null, []))->key());
    }

    public function test_round_trips_through_array(): void
    {
        $spec = new QuerySpec('top_n', 7, ['group_by' => 'sku', 'agg' => 'count', 'n' => 10]);

        $this->assertEquals($spec, QuerySpec::fromArray($spec->toArray()));
    }

    public function test_from_array_rejects_malformed_input(): void
    {
        $this->assertNull(QuerySpec::fromArray([]));
        $this->assertNull(QuerySpec::fromArray(['name' => 42, 'dataset_id' => null, 'params' => []]));
        $this->assertNull(QuerySpec::fromArray(['name' => 'stat_aggregate', 'dataset_id' => '3', 'params' => []]));
        $this->assertNull(QuerySpec::fromArray(['name' => 'stat_aggregate', 'dataset_id' => 3, 'params' => 'nope']));
        $this->assertNotNull(QuerySpec::fromArray(['name' => 'stat_aggregate', 'dataset_id' => 3]));
    }
}
