<?php

namespace Tests\Unit\Directives;

use App\Services\Directives\DirectiveNumber;
use Tests\TestCase;

class DirectiveNumberTest extends TestCase
{
    public function test_it_formats_percent_points_and_counts(): void
    {
        $this->assertSame('2.5%', DirectiveNumber::percent(0.025));
        $this->assertSame('4.1 pts', DirectiveNumber::points(0.041));
        $this->assertSame('1,000', DirectiveNumber::count(1000));
    }

    public function test_it_accepts_a_percentage_written_from_a_fraction(): void
    {
        $this->assertTrue(DirectiveNumber::appearsIn('EMEA nets 2.5% margin.', ['margin' => 0.025]));
    }

    public function test_it_accepts_thousands_separators(): void
    {
        $this->assertTrue(DirectiveNumber::appearsIn('Revenue was 45,859.54 this week.', ['revenue' => 45859.54]));
    }

    public function test_it_rejects_a_number_the_evidence_does_not_contain(): void
    {
        $this->assertFalse(DirectiveNumber::appearsIn('EMEA nets 12.4% margin.', ['margin' => 0.025]));
    }

    public function test_it_rejects_text_where_only_one_of_two_numbers_is_evidenced(): void
    {
        $this->assertFalse(DirectiveNumber::appearsIn('EMEA nets 2.5% on 900 rows.', ['margin' => 0.025, 'rows' => 4]));
    }
}
