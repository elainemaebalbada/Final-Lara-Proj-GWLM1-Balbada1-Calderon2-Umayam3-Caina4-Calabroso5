<?php

namespace Tests\Unit;

use App\Services\Billing\PaymentAllocationService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PaymentAllocationServiceTest extends TestCase
{
    private PaymentAllocationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PaymentAllocationService();
    }

    public function test_it_allocates_payment_to_one_bill(): void
    {
        $result = $this->service->allocate('500.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '500.00',
            ],
        ]);

        $this->assertSame('500.00', $result['allocations'][0]['allocated_amount']);
        $this->assertSame('0.00', $result['allocations'][0]['remaining_balance']);
        $this->assertSame('0.00', $result['unapplied_amount']);
    }

    public function test_it_allocates_payment_across_multiple_bills(): void
    {
        $result = $this->service->allocate('800.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '500.00',
            ],
            [
                'bill_number' => 'AQ-BIL-202612-00002',
                'outstanding_balance' => '500.00',
            ],
        ]);

        $this->assertCount(2, $result['allocations']);
        $this->assertSame('500.00', $result['allocations'][0]['allocated_amount']);
        $this->assertSame('300.00', $result['allocations'][1]['allocated_amount']);
        $this->assertSame('200.00', $result['allocations'][1]['remaining_balance']);
        $this->assertSame('0.00', $result['unapplied_amount']);
    }

    public function test_it_preserves_unapplied_amount_when_payment_exceeds_balances(): void
    {
        $result = $this->service->allocate('1000.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '400.00',
            ],
            [
                'bill_number' => 'AQ-BIL-202612-00002',
                'outstanding_balance' => '300.00',
            ],
        ]);

        $this->assertSame('400.00', $result['allocations'][0]['allocated_amount']);
        $this->assertSame('300.00', $result['allocations'][1]['allocated_amount']);
        $this->assertSame('300.00', $result['unapplied_amount']);
    }

    public function test_it_does_not_allocate_to_zero_balance_bill(): void
    {
        $result = $this->service->allocate('100.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '0.00',
            ],
        ]);

        $this->assertSame([], $result['allocations']);
        $this->assertSame('100.00', $result['unapplied_amount']);
    }

    public function test_it_rejects_zero_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('0.00', []);
    }

    public function test_it_rejects_negative_payment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('-100.00', []);
    }

    public function test_it_rejects_invalid_decimal_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('100.123', []);
    }

    public function test_it_rejects_negative_bill_balance(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('100.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '-50.00',
            ],
        ]);
    }

    public function test_it_rejects_duplicate_bill_numbers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('500.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '200.00',
            ],
            [
                'bill_number' => 'AQ-BIL-202612-00001',
                'outstanding_balance' => '300.00',
            ],
        ]);
    }

    public function test_it_rejects_bill_without_required_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->allocate('100.00', [
            [
                'bill_number' => 'AQ-BIL-202612-00001',
            ],
        ]);
    }
}
