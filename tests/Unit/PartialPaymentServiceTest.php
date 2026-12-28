<?php

namespace Tests\Unit;

use App\Services\Billing\BillBalanceService;
use App\Services\Billing\PartialPaymentService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PartialPaymentServiceTest extends TestCase
{
    private PartialPaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PartialPaymentService(
            new BillBalanceService()
        );
    }

    public function test_it_handles_partial_payment(): void
    {
        $result = $this->service->apply(
            'AQ-BIL-202612-00001',
            '100.00',
            '30.00'
        );

        $this->assertSame('70.00', $result['remaining_balance']);
        $this->assertSame('30.00', $result['applied_amount']);
        $this->assertSame('0.00', $result['unapplied_amount']);
        $this->assertTrue($result['is_partially_paid']);
        $this->assertFalse($result['is_fully_settled']);
    }

    public function test_it_handles_full_payment(): void
    {
        $result = $this->service->apply(
            'AQ-BIL-202612-00001',
            '100.00',
            '100.00'
        );

        $this->assertSame('0.00', $result['remaining_balance']);
        $this->assertSame('100.00', $result['applied_amount']);
        $this->assertTrue($result['is_fully_settled']);
        $this->assertFalse($result['is_partially_paid']);
    }

    public function test_it_handles_payment_exceeding_balance(): void
    {
        $result = $this->service->apply(
            'AQ-BIL-202612-00001',
            '100.00',
            '120.00'
        );

        $this->assertSame('0', $result['remaining_balance']);
        $this->assertSame('100.00', $result['applied_amount']);
        $this->assertSame('20.00', $result['unapplied_amount']);
        $this->assertTrue($result['is_fully_settled']);
    }

    public function test_it_handles_decimal_amounts(): void
    {
        $result = $this->service->apply(
            'AQ-BIL-202612-00001',
            '100.50',
            '20.25'
        );

        $this->assertSame('80.25', $result['remaining_balance']);
        $this->assertSame('20.25', $result['applied_amount']);
    }

    public function test_it_rejects_empty_bill_number(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->apply('', '100.00', '20.00');
    }

    public function test_it_rejects_zero_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->apply(
            'AQ-BIL-202612-00001',
            '100.00',
            '0.00'
        );
    }

    public function test_it_rejects_invalid_payment_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->apply(
            'AQ-BIL-202612-00001',
            '100.00',
            '10.555'
        );
    }

    public function test_it_rejects_negative_outstanding_balance(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->apply(
            'AQ-BIL-202612-00001',
            '-100.00',
            '20.00'
        );
    }
}
