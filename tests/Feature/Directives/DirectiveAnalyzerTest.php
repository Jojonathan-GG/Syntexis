<?php

namespace Tests\Feature\Directives;

use App\Services\Directives\DirectiveAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectiveAnalyzerTest extends TestCase
{
    use InteractsWithDirectiveData, RefreshDatabase;

    public function test_it_flags_a_segment_below_the_dataset_margin(): void
    {
        $this->allowSmallSamples();
        [$dataset] = $this->datasetWith($this->rowsForSegment(['EMEA' => [0.02, 0.03], 'AMER' => [0.30, 0.28]]));

        $directives = (new DirectiveAnalyzer)->analyze($dataset);

        $directive = $this->only($directives, 'margin_gap');

        $this->assertSame('pricing', $directive['action']);
        $this->assertSame(['field' => 'region', 'value' => 'EMEA'], $directive['segment']);
        $this->assertSame('high', $directive['priority']);
        $this->assertSame(2, $directive['sample_size']);
        $this->assertEqualsWithDelta(0.025, $directive['evidence']['margin'], 0.0001);
        $this->assertEqualsWithDelta(0.1575, $directive['evidence']['dataset_margin'], 0.0001);
        $this->assertStringContainsString('2.5%', $directive['summary']);
    }

    public function test_it_flags_discounts_that_do_not_pay_for_themselves(): void
    {
        $this->allowSmallSamples();
        [$dataset] = $this->datasetWith([
            ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '5', 'discount_rate' => '0.20'],
            ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '5', 'discount_rate' => '0.30'],
            ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '20', 'discount_rate' => '0.02'],
            ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '20', 'discount_rate' => '0.05'],
            // a second segment is needed for any dimension to exist at all
            ['region' => 'AMER', 'revenue_usd' => '100', 'net_profit_usd' => '12.5', 'discount_rate' => '0.10'],
            ['region' => 'AMER', 'revenue_usd' => '100', 'net_profit_usd' => '12.5', 'discount_rate' => '0.10'],
        ]);

        $directive = $this->only((new DirectiveAnalyzer)->analyze($dataset), 'discount_not_paying');

        $this->assertSame('discount', $directive['action']);
        $this->assertEqualsWithDelta(0.05, $directive['evidence']['high_discount_margin'], 0.0001);
        $this->assertEqualsWithDelta(0.20, $directive['evidence']['low_discount_margin'], 0.0001);
    }

    public function test_it_flags_high_margin_segments_with_a_small_volume_share(): void
    {
        $this->allowSmallSamples();
        [$dataset] = $this->datasetWith($this->rowsForSegment(
            ['EMEA' => [0.40], 'AMER' => [0.05, 0.05, 0.05, 0.05]],
            units: ['EMEA' => [1], 'AMER' => [20, 20, 20, 20]],
        ));

        $this->assertSame('marketing', $this->only((new DirectiveAnalyzer)->analyze($dataset), 'high_margin_low_volume')['action']);
    }

    public function test_it_flags_revenue_concentration(): void
    {
        $this->allowSmallSamples();
        [$dataset] = $this->datasetWith($this->rowsForSegment(
            ['EMEA' => [0.2, 0.2, 0.2], 'AMER' => [0.2]],
            revenue: ['EMEA' => [900, 900, 900], 'AMER' => [100]],
        ));

        $directive = $this->only((new DirectiveAnalyzer)->analyze($dataset), 'revenue_concentration');

        $this->assertSame('risk', $directive['action']);
        $this->assertEqualsWithDelta(0.9643, $directive['evidence']['revenue_share'], 0.001);
    }

    public function test_it_returns_no_directives_when_the_dataset_is_unrecognisable(): void
    {
        $this->allowSmallSamples();
        [$dataset] = $this->datasetWith([['id' => 'a'], ['id' => 'b']]);

        $this->assertSame([], (new DirectiveAnalyzer)->analyze($dataset));
    }

    public function test_it_skips_segments_under_the_minimum_sample(): void
    {
        $this->allowSmallSamples();
        config(['directives.min_sample' => 3]);
        [$dataset] = $this->datasetWith($this->rowsForSegment(['EMEA' => [0.01], 'AMER' => [0.4]]));

        $this->assertSame([], (new DirectiveAnalyzer)->analyze($dataset));
    }
}
