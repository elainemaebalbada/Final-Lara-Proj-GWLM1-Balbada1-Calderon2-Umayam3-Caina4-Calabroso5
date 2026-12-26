<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\CollectionSummaryCalculator;
use App\Services\Reports\ReportFilter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CollectionSummaryCalculatorTest extends TestCase
{
    private const ROW = [
        'report_date' => '2026-12-31',
        'payment_method' => 'CASH',
        'collector_id' => 3,
        'amount' => '100.10',
    ];

    private function summary(array $rows, array $refunds = []): array
    {
        return (new CollectionSummaryCalculator)->summarize($rows, $refunds);
    }

    public function test_empty_report_has_zero_totals(): void
    {
        $report = $this->summary([]);
        self::assertSame(['gross' => '0.00', 'refunds' => '0.00', 'net' => '0.00'], $report['totals']);
        self::assertSame([], $report['daily']);
    }

    public function test_same_day_centavos_are_exact(): void
    {
        $report = $this->summary([self::ROW, ['amount' => '0.20'] + self::ROW]);
        self::assertSame('100.30', $report['daily']['2026-12-31']['gross']);
    }

    public function test_refund_uses_actual_disbursement_date_across_years(): void
    {
        $report = $this->summary([self::ROW], [['report_date' => '2027-01-01', 'amount' => '20']]);
        self::assertSame('100.10', $report['annual'][2026]['net']);
        self::assertSame('-20.00', $report['annual'][2027]['net']);
        self::assertSame('20.00', $report['monthly']['2027-01']['refunds']);
        self::assertSame('80.10', $report['totals']['net']);
    }

    public function test_periods_are_sorted_and_months_roll_up(): void
    {
        $report = $this->summary([self::ROW, ['report_date' => '2026-01-01'] + self::ROW]);
        self::assertSame(['2026-01', '2026-12'], array_keys($report['monthly']));
        self::assertSame('200.20', $report['annual'][2026]['gross']);
    }

    public function test_gross_breakdowns_keep_channels_and_collectors_separate(): void
    {
        $report = $this->summary([
            self::ROW,
            ['payment_method' => 'EWALLET', 'collector_id' => '3', 'amount' => '50'] + self::ROW,
            ['payment_method' => 'BANK_TRANSFER', 'collector_id' => 4, 'amount' => '5'] + self::ROW,
        ]);
        self::assertSame(['CASH' => '100.10', 'EWALLET' => '50.00', 'BANK_TRANSFER' => '5.00'], $report['gross_by_method']);
        self::assertSame([3 => '150.10', 4 => '5.00'], $report['gross_by_collector']);
    }

    public function test_only_filtered_rows_contribute(): void
    {
        $rows = [self::ROW, ['collector_id' => 4] + self::ROW];
        $selected = (new ReportFilter)->apply($rows, '2026-12-01', '2026-12-31', ['collector_id' => 3]);
        self::assertSame('100.10', $this->summary($selected)['totals']['gross']);
    }

    public function test_invalid_calendar_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->summary([['report_date' => '2026-02-29'] + self::ROW]);
    }

    public function test_negative_refund_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->summary([], [['amount' => '-10'] + self::ROW]);
    }

    public function test_extra_precision_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->summary([['amount' => '0.001'] + self::ROW]);
    }

    public function test_unknown_method_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->summary([['payment_method' => 'UNKNOWN'] + self::ROW]);
    }

    public function test_missing_collector_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->summary([['collector_id' => null] + self::ROW]);
    }
}
