<?php

namespace Tests\Unit\A2ui;

use App\Services\A2ui\Data\QueryResult;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QueryResultTest extends TestCase
{
    public function test_it_exposes_its_key_payload_and_computed_at(): void
    {
        $computedAt = Carbon::parse('2026-12-09 10:00:00');
        $result = new QueryResult('stat_aggregate:3:abc', ['value' => 10, 'series' => [1, 2]], $computedAt);

        $this->assertSame('stat_aggregate:3:abc', $result->key);
        $this->assertSame(['value' => 10, 'series' => [1, 2]], $result->payload);
        $this->assertSame($computedAt, $result->computedAt);
    }
}
