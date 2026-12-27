<?php

namespace Tests\Unit;

use App\Services\Billing\PaymentReversalService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PaymentReversalServiceTest extends TestCase
{
    private PaymentReversalService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PaymentReversalService();
    }

    private function payment(): array
    {
        return [
            'bill_number' => 'AQ-BIL-202612-00001',
            'amount' => '100.00',
            'reference_number' => 'PAY-001',
        ];
    }

    public function test_it_creates_a_full_reversal_record(): void
    {
        $result = $this->service->reverse(
            $this->payment(),
            '100.00',
            'Duplicate payment',
            '2026-12-27 10:00:00',
            1
        );

        $this->assertSame('100.00', $result['reversal_amount']);
        $this->assertSame('100.00', $result['total_reversed_amount']);
        $this->assertSame('0.00', $result['remaining_reversible_amount']);
        $this->assertSame('PAY-001', $result['payment_reference']);
        $this->assertSame('Duplicate payment', $result['reason']);
    }

    public function test_it_creates_a_partial_reversal_record(): void
    {
        $result = $this->service->reverse(
            $this->payment(),
            '30.00',
            'Partial correction',
            '2026-12-27 10:00:00'
        );

        $this->assertSame('30.00', $result['total_reversed_amount']);
        $this->assertSame('70.00', $result['remaining_reversible_amount']);
    }

    public function test_it_accounts_for_previous_reversals(): void
    {
        $result = $this->service->reverse(
            $this->payment(),
            '20.00',
            'Additional reversal',
            '2026-12-27 10:00:00',
            null,
            '50.00'
        );

        $this->assertSame('70.00', $result['total_reversed_amount']);
        $this->assertSame('30.00', $result['remaining_reversible_amount']);
    }

    public function test_it_rejects_reversal_exceeding_original_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $this->payment(),
            '60.00',
            'Excess reversal',
            '2026-12-27 10:00:00',
            null,
            '50.00'
        );
    }

    public function test_it_rejects_empty_bill_number(): void
    {
        $payment = $this->payment();
        $payment['bill_number'] = '';

        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $payment,
            '20.00',
            'Correction',
            '2026-12-27 10:00:00'
        );
    }

    public function test_it_rejects_zero_reversal_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $this->payment(),
            '0.00',
            'Correction',
            '2026-12-27 10:00:00'
        );
    }

    public function test_it_rejects_negative_previous_reversal_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $this->payment(),
            '20.00',
            'Correction',
            '2026-12-27 10:00:00',
            null,
            '-10.00'
        );
    }

    public function test_it_rejects_empty_reversal_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $this->payment(),
            '20.00',
            '   ',
            '2026-12-27 10:00:00'
        );
    }

    public function test_it_rejects_invalid_reversal_date(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $this->payment(),
            '20.00',
            'Correction',
            'invalid-date'
        );
    }

    public function test_it_rejects_invalid_reversal_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->reverse(
            $this->payment(),
            '20.555',
            'Correction',
            '2026-12-27 10:00:00'
        );
    }
}
