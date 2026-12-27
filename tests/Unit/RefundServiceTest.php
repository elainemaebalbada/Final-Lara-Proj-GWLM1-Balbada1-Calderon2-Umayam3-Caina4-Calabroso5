<?php

namespace Tests\Unit;

use App\Services\Billing\RefundService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RefundServiceTest extends TestCase
{
    private RefundService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new RefundService();
    }

    private function payment(): array
    {
        return [
            'bill_number' => 'AQ-BIL-202612-00001',
            'amount' => '100.00',
            'reference_number' => 'PAY-001',
        ];
    }

    public function test_it_creates_a_refund_record(): void
    {
        $result = $this->service->create(
            $this->payment(),
            '50.00',
            'Overpayment correction',
            '2026-12-27 10:00:00',
            1
        );

        $this->assertSame('50.00', $result['refund_amount']);
        $this->assertSame('50.00', $result['total_refunded_amount']);
        $this->assertSame('50.00', $result['remaining_refundable_amount']);
        $this->assertSame('PAY-001', $result['payment_reference']);
    }

    public function test_it_accounts_for_previous_refunds(): void
    {
        $result = $this->service->create(
            $this->payment(),
            '20.00',
            'Additional refund',
            '2026-12-27 10:00:00',
            null,
            '50.00'
        );

        $this->assertSame('70.00', $result['total_refunded_amount']);
        $this->assertSame('30.00', $result['remaining_refundable_amount']);
    }

    public function test_it_rejects_refund_exceeding_original_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->create(
            $this->payment(),
            '60.00',
            'Excess refund',
            '2026-12-27 10:00:00',
            null,
            '50.00'
        );
    }

    public function test_it_allocates_refund_across_bills_in_input_order(): void
    {
        $result = $this->service->allocate('80.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'paid_amount' => '50.00',
            ],
            [
                'bill_number' => 'AQ-BIL-202612-00002',
                'paid_amount' => '50.00',
            ],
        ]);

        $this->assertSame(2, count($result['allocations']));
        $this->assertSame(
            'AQ-BIL-202612-00001',
            $result['allocations'][0]['bill_number']
        );
        $this->assertSame('50.00', $result['allocations'][0]['refund_amount']);
        $this->assertSame('30.00', $result['allocations'][1]['refund_amount']);
        $this->assertSame('0.00', $result['unapplied_amount']);
    }

    public function test_it_returns_unapplied_refund_amount(): void
    {
        $result = $this->service->allocate('120.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'paid_amount' => '100.00',
            ],
        ]);

        $this->assertSame('100.00', $result['allocations'][0]['refund_amount']);
        $this->assertSame('20.00', $result['unapplied_amount']);
    }

    public function test_it_accounts_for_previous_refunds_during_allocation(): void
    {
        $result = $this->service->allocate('40.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'paid_amount' => '100.00',
                'previously_refunded_amount' => '30.00',
            ],
        ]);

        $this->assertSame('40.00', $result['allocations'][0]['refund_amount']);
        $this->assertSame(
            '30.00',
            $result['allocations'][0]['remaining_refundable_amount']
        );
        $this->assertSame('0.00', $result['unapplied_amount']);
    }

    public function test_it_rejects_duplicate_bill_numbers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('50.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'paid_amount' => '50.00',
            ],
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'paid_amount' => '50.00',
            ],
        ]);
    }

    public function test_it_rejects_refund_exceeding_paid_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('50.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'paid_amount' => '100.00',
                'previously_refunded_amount' => '120.00',
            ],
        ]);
    }

    public function test_it_rejects_zero_refund_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('0.00', []);
    }

    public function test_it_rejects_empty_refund_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->create(
            $this->payment(),
            '20.00',
            '   ',
            '2026-12-27 10:00:00'
        );
    }

    public function test_it_rejects_invalid_refund_date(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->create(
            $this->payment(),
            '20.00',
            'Correction',
            'invalid-date'
        );
    }
}
