<?php

namespace Tests\Unit;

use App\Support\BillingPeriod;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BillingPeriodTest extends TestCase
{
    public function test_valid_date_is_accepted(): void
    {
        $this->assertTrue(
            BillingPeriod::isValidDate('2026-01-01')
        );
    }

    public function test_invalid_calendar_date_is_rejected(): void
    {
        $this->assertFalse(
            BillingPeriod::isValidDate('2026-02-30')
        );
    }

    public function test_invalid_date_format_is_rejected(): void
    {
        $this->assertFalse(
            BillingPeriod::isValidDate('01-31-2026')
        );
    }

    public function test_empty_date_is_rejected(): void
    {
        $this->assertFalse(
            BillingPeriod::isValidDate('')
        );
    }

    public function test_valid_date_range_is_accepted(): void
    {
        $this->assertTrue(
            BillingPeriod::validateRange(
                '2026-01-01',
                '2026-01-31'
            )
        );
    }

    public function test_same_start_and_end_date_is_accepted(): void
    {
        $this->assertTrue(
            BillingPeriod::validateRange(
                '2026-01-15',
                '2026-01-15'
            )
        );
    }

    public function test_end_date_before_start_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillingPeriod::validateRange(
            '2026-01-31',
            '2026-01-01'
        );
    }

    public function test_invalid_start_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillingPeriod::validateRange(
            '2026-02-30',
            '2026-03-31'
        );
    }

    public function test_invalid_end_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BillingPeriod::validateRange(
            '2026-01-01',
            '2026-02-30'
        );
    }
}
