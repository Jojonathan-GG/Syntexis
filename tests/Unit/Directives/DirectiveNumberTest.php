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
}
