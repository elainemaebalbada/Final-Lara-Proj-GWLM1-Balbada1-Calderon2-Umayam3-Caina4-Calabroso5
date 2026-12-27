<?php

namespace Tests\Unit;

use App\Services\Billing\ReceiptService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ReceiptServiceTest extends TestCase
{
    private ReceiptService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ReceiptService();
    }

    public function test_it_generates_receipt_from_valid_payment(): void
    {
        $result = $this->service->generate(
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'amount' => '500.00',
                'reference_number' => 'PAY-001',
            ],
            2026,
            1,
            '2026-12-27 10:30:00',
            5
        );

        $this->assertSame('AQ-REC-2026-000001', $result['receipt_number']);
        $this->assertSame('PAY-001', $result['payment_reference']);
        $this->assertSame('AQ-BIL-202612-00001', $result['bill_number']);
        $this->assertSame('500.00', $result['amount']);
        $this->assertSame('2026-12-27 10:30:00', $result['issued_at']);
        $this->assertSame(5, $result['issued_by']);
    }

    public function test_it_allows_null_payment_reference(): void
    {
        $result = $this->service->generate(
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'amount' => '100.00',
            ],
            2026,
            2,
            '2026-12-27 10:30:00'
        );

        $this->assertNull($result['payment_reference']);
        $this->assertNull($result['issued_by']);
    }

    public function test_it_rejects_missing_bill_number(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generate(
            ['amount' => '100.00'],
            2026,
            1,
            '2026-12-27 10:30:00'
        );
    }

    public function test_it_rejects_missing_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generate(
            ['bill_number' => 'AQ-BIL-202612-00001'],
            2026,
            1,
            '2026-12-27 10:30:00'
        );
    }

    public function test_it_rejects_zero_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generate(
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'amount' => '0.00',
            ],
            2026,
            1,
            '2026-12-27 10:30:00'
        );
    }

    public function test_it_rejects_invalid_amount_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generate(
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'amount' => '100.123',
            ],
            2026,
            1,
            '2026-12-27 10:30:00'
        );
    }

    public function test_it_rejects_invalid_issue_date(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generate(
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'amount' => '100.00',
            ],
            2026,
            1,
            'invalid-date'
        );
    }

    public function test_it_rejects_invalid_receipt_sequence(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->generate(
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'amount' => '100.00',
            ],
            2026,
            0,
            '2026-12-27 10:30:00'
        );
    }
}
