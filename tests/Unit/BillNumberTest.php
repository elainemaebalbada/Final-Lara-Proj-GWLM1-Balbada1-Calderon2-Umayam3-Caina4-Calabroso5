<?php

namespace Tests\Unit;

use App\Support\BillNumber;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BillNumberTest extends TestCase
{
    public function test_bill_number_is_generated_correctly(): void
    {
        $this->assertSame(
            'AQ-BIL-202601-00001',
            BillNumber::generate(2026, 1, 1)
        );
    }

    public function test_valid_bill_number_is_accepted(): void
    {
        $this->assertTrue(
            BillNumber::isValid('AQ-BIL-202601-00001')
        );
    }

    public function test_invalid_bill_number_is_rejected(): void
    {
        $this->assertFalse(
            BillNumber::isValid('INVALID-00001')
        );
    }

    public function test_last_sequence_number_is_generated_correctly(): void
    {
        $this->assertSame(
            'AQ-BIL-202612-99999',
            BillNumber::generate(2026, 12, 99999)
        );
    }

    public function test_invalid_year_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillNumber::generate(1999, 1, 1);
    }

    public function test_year_above_limit_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillNumber::generate(10000, 1, 1);
    }

    public function test_invalid_month_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillNumber::generate(2026, 13, 1);
    }

    public function test_zero_month_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillNumber::generate(2026, 0, 1);
    }

    public function test_zero_sequence_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillNumber::generate(2026, 1, 0);
    }

    public function test_sequence_above_limit_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillNumber::generate(2026, 1, 100000);
    }

    public function test_bill_number_with_wrong_format_is_rejected(): void
    {
        $this->assertFalse(
            BillNumber::isValid('AQ-BIL-2026-00001')
        );
    }
}
