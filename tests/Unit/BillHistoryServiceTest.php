<?php

namespace Tests\Unit;

use App\Services\Billing\BillHistoryService;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BillHistoryServiceTest extends TestCase
{
    private function sampleBills(): Collection
    {
        return collect([
            [
                'number' => 'AQ-BIL-202612-00001',
                'meter_number' => 'MTR-001',
                'owner_name_snapshot' => 'Juan Dela Cruz',
                'billing_period' => '2026-12-01',
                'bill_type' => 'regular',
                'issue_status' => 'issued',
                'total_amount' => '500.00',
                'created_at' => '2026-12-10',
            ],
            [
                'number' => 'AQ-BIL-202612-00002',
                'meter_number' => 'MTR-002',
                'owner_name_snapshot' => 'Maria Santos',
                'billing_period' => '2026-12-01',
                'bill_type' => 'regular',
                'issue_status' => 'pending',
                'total_amount' => '300.00',
                'created_at' => '2026-12-11',
            ],
            [
                'number' => 'AQ-BIL-202611-00001',
                'meter_number' => 'MTR-003',
                'owner_name_snapshot' => 'Pedro Reyes',
                'billing_period' => '2026-11-01',
                'bill_type' => 'adjustment',
                'issue_status' => 'issued',
                'total_amount' => '700.00',
                'created_at' => '2026-11-10',
            ],
        ]);
    }

    public function test_it_returns_all_bills_by_default(): void
    {
        $result = (new BillHistoryService())->search($this->sampleBills());

        $this->assertSame(3, $result['total']);
        $this->assertSame(15, $result['per_page']);
        $this->assertSame(1, $result['current_page']);
        $this->assertCount(3, $result['data']);
    }

    public function test_it_searches_bill_number_meter_number_and_owner_name(): void
    {
        $service = new BillHistoryService();

        foreach (['00002', 'MTR-002', 'Maria'] as $term) {
            $result = $service->search(
                $this->sampleBills(),
                ['search' => $term]
            );

            $this->assertSame(1, $result['total']);
        }
    }

    public function test_it_filters_by_billing_period(): void
    {
        $result = (new BillHistoryService())->search(
            $this->sampleBills(),
            ['billing_period' => '2026-11-01']
        );

        $this->assertSame(1, $result['total']);
        $this->assertSame('Pedro Reyes', $result['data']->first()['owner_name_snapshot']);
    }

    public function test_it_filters_by_bill_type(): void
    {
        $result = (new BillHistoryService())->search(
            $this->sampleBills(),
            ['bill_type' => 'adjustment']
        );

        $this->assertSame(1, $result['total']);
    }

    public function test_it_filters_by_issue_status(): void
    {
        $result = (new BillHistoryService())->search(
            $this->sampleBills(),
            ['issue_status' => 'issued']
        );

        $this->assertSame(2, $result['total']);
    }

    public function test_it_sorts_bills_in_ascending_order(): void
    {
        $result = (new BillHistoryService())->search(
            $this->sampleBills(),
            [],
            'number',
            'asc'
        );

        $this->assertSame(
            'AQ-BIL-202611-00001',
            $result['data']->first()['number']
        );
    }

    public function test_it_sorts_bills_in_descending_order(): void
    {
        $result = (new BillHistoryService())->search(
            $this->sampleBills(),
            [],
            'number',
            'desc'
        );

        $this->assertSame(
            'AQ-BIL-202612-00002',
            $result['data']->first()['number']
        );
    }

    public function test_it_paginates_bill_results(): void
    {
        $result = (new BillHistoryService())->search(
            $this->sampleBills(),
            [],
            'number',
            'asc',
            2,
            2
        );

        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['current_page']);
        $this->assertSame(2, $result['last_page']);
        $this->assertCount(1, $result['data']);
    }

    public function test_it_rejects_unsupported_sort_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new BillHistoryService())->search(
            $this->sampleBills(),
            [],
            'password'
        );
    }

    public function test_it_rejects_invalid_sort_direction(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new BillHistoryService())->search(
            $this->sampleBills(),
            [],
            'number',
            'sideways'
        );
    }

    public function test_it_rejects_invalid_pagination_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new BillHistoryService())->search(
            $this->sampleBills(),
            [],
            'number',
            'asc',
            0,
            1
        );
    }

    public function test_it_rejects_unsupported_filter_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new BillHistoryService())->search(
            $this->sampleBills(),
            ['password' => 'secret']
        );
    }
}
