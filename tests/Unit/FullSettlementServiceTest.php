<?php

namespace Tests\Unit;

use App\Services\Billing\FullSettlementService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FullSettlementServiceTest extends TestCase
{
    private FullSettlementService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new FullSettlementService();
    }

    public function test_it_handles_exact_full_payment(): void
    {
        $result = $this->service->settle(
            'AQ-BIL-202612-00001',
            '100.00',
            '100.00'
        );

        $this->assertSame('100.00', $result['settled_amount']);
        $this->assertSame('0.00', $result['remaining_balance']);
        $this->assertSame('0.00', $result['unapplied_amount']);
        $this->assertTrue($result['is_fully_settled']);
    }

    public function test_it_handles_excess_payment(): void
    {
        $result = $this->service->settle(
            'AQ-BIL-202612-00001',
            '100.00',
            '120.00'
        );

        $this->assertSame('100.00', $result['settled_amount']);
        $this->assertSame('0.00', $result['remaining_balance']);
        $this->assertSame('20.00', $result['unapplied_amount']);
        $this->assertTrue($result['is_fully_settled']);
    }

    public function test_it_rejects_insufficient_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->settle(
            'AQ-BIL-202612-00001',
            '100.00',
            '50.00'
        );
    }

    public function test_it_rejects_empty_bill_number(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->settle('', '100.00', '100.00');
    }

    public function test_it_rejects_zero_outstanding_balance(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->settle(
            'AQ-BIL-202612-00001',
            '0.00',
            '100.00'
        );
    }

    public function test_it_rejects_zero_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->settle(
            'AQ-BIL-202612-00001',
            '100.00',
            '0.00'
        );
    }

    public function test_it_rejects_invalid_payment_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->settle(
            'AQ-BIL-202612-00001',
            '100.00',
            '100.555'
        );
    }

    public function test_it_rejects_negative_outstanding_balance(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->settle(
            'AQ-BIL-202612-00001',
            '-100.00',
            '100.00'
        );
    }
}
