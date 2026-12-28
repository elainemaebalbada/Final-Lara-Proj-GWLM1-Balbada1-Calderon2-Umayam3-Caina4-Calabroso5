<?php

namespace Tests\Unit;

use App\Services\Billing\BillBalanceService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BillBalanceServiceTest extends TestCase
{
    public function test_it_calculates_adjusted_bill(): void
    {
        $service = new BillBalanceService();

        $this->assertSame(
            '110.00',
            $service->calculateAdjustedBill(
                '100.00',
                '20.00',
                '10.00'
            )
        );
    }

    public function test_it_calculates_outstanding_balance(): void
    {
        $service = new BillBalanceService();

        $this->assertSame(
            '60.00',
            $service->calculateOutstandingBalance(
                '100.00',
                '40.00'
            )
        );
    }

    public function test_outstanding_balance_is_zero_when_fully_settled(): void
    {
        $service = new BillBalanceService();

        $this->assertSame(
            '0.00',
            $service->calculateOutstandingBalance(
                '100.00',
                '100.00'
            )
        );
    }

    public function test_outstanding_balance_never_becomes_negative(): void
    {
        $service = new BillBalanceService();

        $this->assertSame(
            '0',
            $service->calculateOutstandingBalance(
                '100.00',
                '120.00'
            )
        );
    }

    public function test_negative_amount_is_rejected(): void
    {
        $service = new BillBalanceService();

        $this->expectException(InvalidArgumentException::class);

        $service->calculateAdjustedBill(
            '-100.00',
            '20.00',
            '10.00'
        );
    }
}
