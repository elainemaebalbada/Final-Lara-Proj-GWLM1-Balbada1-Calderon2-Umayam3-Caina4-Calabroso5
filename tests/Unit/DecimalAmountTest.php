<?php

namespace Tests\Unit;

use App\Support\DecimalAmount;
use PHPUnit\Framework\TestCase;

class DecimalAmountTest extends TestCase
{
    public function test_it_adds_decimal_amounts_exactly(): void
    {
        $this->assertSame(
            '100.30',
            DecimalAmount::add('99.10', '1.20')
        );
    }

    public function test_it_subtracts_decimal_amounts_exactly(): void
    {
        $this->assertSame(
            '98.75',
            DecimalAmount::subtract('100.00', '1.25')
        );
    }

    public function test_it_multiplies_decimal_amounts_exactly(): void
    {
        $this->assertSame(
            '12.375',
            DecimalAmount::multiply('4.125', '3')
        );
    }

    public function test_it_compares_decimal_amounts(): void
    {
        $this->assertSame(
            1,
            DecimalAmount::compare('10.01', '10.00')
        );

        $this->assertSame(
            0,
            DecimalAmount::compare('10.00', '10.0')
        );

        $this->assertSame(
            -1,
            DecimalAmount::compare('9.99', '10.00')
        );
    }
}
