<?php

namespace Tests\Unit;

use App\Support\Decimal;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public function test_decimal_avoids_binary_float_precision_drift(): void
    {
        $this->assertSame('0.30', Decimal::add('0.1', '0.2', 2));
        $this->assertSame('19.99', Decimal::mul('2.000', '9.995', 2));
        $this->assertSame('10.01', Decimal::round('10.005', 2));
        $this->assertSame('10.00', Decimal::round('10.004', 2));
        $this->assertSame('1,234,567.89', Decimal::format('1234567.89', 2));
        $this->assertSame('-500.00', Decimal::format('-500', 2));
    }
}
