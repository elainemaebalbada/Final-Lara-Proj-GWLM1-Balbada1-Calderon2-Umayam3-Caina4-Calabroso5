<?php

namespace Tests\Unit;

use App\Services\Billing\BillNumberService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BillNumberServiceTest extends TestCase
{
    public function test_it_generates_a_bill_number(): void
    {
        $service = new BillNumberService();

        $this->assertSame(
            'AQ-BIL-202612-00001',
            $service->generate(2026, 12, 1)
        );
    }

    public function test_it_accepts_a_valid_bill_number(): void
    {
        $service = new BillNumberService();

        $this->assertTrue(
            $service->isValid('AQ-BIL-202612-00001')
        );
    }

    public function test_it_rejects_an_invalid_bill_number(): void
    {
        $service = new BillNumberService();

        $this->assertFalse(
            $service->isValid('INVALID-00001')
        );
    }

    public function test_it_validates_and_returns_bill_number(): void
    {
        $service = new BillNumberService();

        $this->assertSame(
            'AQ-BIL-202612-00001',
            $service->validate('AQ-BIL-202612-00001')
        );
    }

    public function test_it_rejects_invalid_bill_number_during_validation(): void
    {
        $service = new BillNumberService();

        $this->expectException(InvalidArgumentException::class);

        $service->validate('INVALID-00001');
    }

    public function test_it_rejects_invalid_sequence_during_generation(): void
    {
        $service = new BillNumberService();

        $this->expectException(InvalidArgumentException::class);

        $service->generate(2026, 12, 0);
    }
}
