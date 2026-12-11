<?php

namespace Tests\Feature\Directives;

use App\Services\Directives\SegmentStats;
use Tests\TestCase;

class SegmentStatsTest extends TestCase
{
    private const ROLES = [
        'revenue' => 'revenue_usd',
        'profit' => 'net_profit_usd',
        'quantity' => null,
        'cost' => null,
        'discount' => null,
        'time' => null,
        'status' => null,
        'dimensions' => ['region'],
    ];

    public function test_it_totals_the_sample_and_segment_shares(): void
    {
        $rows = collect([
            ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '10'],
            ['region' => 'EMEA', 'revenue_usd' => '300', 'net_profit_usd' => '30'],
            ['region' => 'AMER', 'revenue_usd' => '400', 'net_profit_usd' => '80'],
            ['region' => '', 'revenue_usd' => '200', 'net_profit_usd' => '20'],
        ]);

        $stats = SegmentStats::for(self::ROLES, $rows);

        $this->assertEqualsWithDelta(1000.0, $stats->total()['revenue'], 0.0001);
        $this->assertEqualsWithDelta(0.14, $stats->total()['margin'], 0.0001);
        $this->assertSame(4, $stats->total()['rows']);
        $this->assertEqualsWithDelta(400.0, $stats->segments('region')['AMER']['revenue'], 0.0001);
        $this->assertEqualsWithDelta(0.4, $stats->segments('region')['AMER']['revenue_share'], 0.0001);
        $this->assertArrayNotHasKey('', $stats->segments('region'));
        $this->assertCount(4, $stats->rows());
    }

    public function test_it_returns_a_null_margin_when_revenue_is_zero(): void
    {
        $stats = SegmentStats::for(self::ROLES, collect([
            ['region' => 'EMEA', 'revenue_usd' => '0', 'net_profit_usd' => '5'],
        ]));

        $this->assertNull($stats->total()['margin']);
        $this->assertNull($stats->segments('region')['EMEA']['margin']);
        $this->assertEqualsWithDelta(0.0, $stats->segments('region')['EMEA']['revenue_share'], 0.0001);
    }

    public function test_it_ignores_rows_without_a_segment_value(): void
    {
        $stats = SegmentStats::for(self::ROLES, collect([
            ['region' => '  ', 'revenue_usd' => '10'],
            ['revenue_usd' => '5'],
        ]));

        $this->assertSame([], $stats->segments('region'));
        $this->assertSame(2, $stats->total()['rows']);
    }
}
