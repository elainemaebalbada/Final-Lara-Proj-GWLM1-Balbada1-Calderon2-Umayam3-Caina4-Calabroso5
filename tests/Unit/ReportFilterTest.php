<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\ReportFilter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ReportFilterTest extends TestCase
{
    private const ROW = [
        'report_date' => '2024-02-29',
        'meter_number' => '0007',
        'collector_id' => 3,
        'classification_id' => 2,
        'owner' => 'Sample A',
        'payment_method' => 'CASH',
        'status' => 'SUBMITTED',
    ];

    private function select(array $filters): array
    {
        return (new ReportFilter)->apply([self::ROW], '2024-02-29', '2024-02-29', $filters);
    }

    public function test_range_includes_both_boundaries_and_preserves_order(): void
    {
        $rows = array_map(fn ($date) => ['report_date' => $date], [
            '2023-12-30', '2024-01-01', '2023-12-31', '2024-01-02',
        ]);
        self::assertSame([$rows[1], $rows[2]], (new ReportFilter)->apply($rows, '2023-12-31', '2024-01-01'));
    }

    public function test_single_leap_day_and_combined_filters(): void
    {
        $filters = self::ROW;
        unset($filters['report_date']);
        $filters['collector_id'] = '3';
        self::assertSame([self::ROW], $this->select($filters));
    }

    public function test_each_filter_can_exclude_a_row(): void
    {
        foreach (['owner', 'payment_method', 'status', 'classification_id', 'collector_id'] as $key) {
            self::assertSame([], $this->select(['meter_number' => '0007', $key => '99']), $key);
        }
    }

    public function test_meter_leading_zeros_are_significant(): void
    {
        self::assertSame([], $this->select(['meter_number' => '7']));
    }

    public function test_numeric_meter_filter_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->select(['meter_number' => 7]);
    }

    public function test_reversed_range_is_rejected_even_without_rows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ReportFilter)->apply([], '2026-02-02', '2026-02-01');
    }

    public function test_impossible_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ReportFilter)->apply([], '2026-02-29', '2026-03-01');
    }

    public function test_unknown_filter_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->select(['typo' => 'CASH']);
    }

    public function test_missing_row_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ReportFilter)->apply([[]], '2026-01-01', '2026-01-31');
    }

    public function test_missing_filter_field_does_not_match(): void
    {
        $rows = [['report_date' => '2026-01-01']];
        self::assertSame([], (new ReportFilter)->apply($rows, '2026-01-01', '2026-01-31', ['collector_id' => 3]));
    }
}
