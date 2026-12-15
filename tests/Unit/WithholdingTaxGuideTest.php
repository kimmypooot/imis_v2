<?php

namespace Tests\Unit;

use App\Support\HR\Payroll\WithholdingTaxGuide;
use PHPUnit\Framework\TestCase;

class WithholdingTaxGuideTest extends TestCase
{
    public function test_the_monthly_table_applies_the_fixed_amount_and_rate_of_each_bracket(): void
    {
        $guide = new WithholdingTaxGuide;

        $this->assertSame(0.0, $guide->forMonthlyTaxable(20833));
        $this->assertSame(827.55, $guide->forMonthlyTaxable(26350));      // 15% of the excess over 20,833
        $this->assertSame(1875.0, $guide->forMonthlyTaxable(33333));      // the fixed amount at the start of the next bracket
        $this->assertSame(8541.8, $guide->forMonthlyTaxable(66667));
        $this->assertSame(33541.8, $guide->forMonthlyTaxable(166667));
        $this->assertSame(183541.8, $guide->forMonthlyTaxable(666667));
        $this->assertSame(0.0, $guide->forMonthlyTaxable(0));
    }
}
