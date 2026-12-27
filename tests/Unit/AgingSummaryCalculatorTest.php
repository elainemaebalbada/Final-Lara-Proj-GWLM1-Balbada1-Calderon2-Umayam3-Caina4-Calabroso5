<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\AgingSummaryCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AgingSummaryCalculatorTest extends TestCase
{
    private function bill(string $due, string $balance): array
    {
        return ['original_due_date' => $due, 'outstanding_balance' => $balance];
    }

    private function report(array $rows, string $cutoff = '2026-04-02'): array
    {
        return (new AgingSummaryCalculator)->summarize($rows, $cutoff);
    }

    public function test_empty_report_keeps_all_five_buckets(): void
    {
        $result = $this->report([]);
        self::assertSame(['Current', '1-30', '31-60', '61-90', '>90'], array_keys($result['buckets']));
        self::assertSame(0, $result['bill_count']);
        self::assertSame('0.00', $result['total_outstanding']);
    }

    public function test_each_bill_contributes_to_one_bucket(): void
    {
        $result = $this->report([
            $this->bill('2026-04-02', '1'),
            $this->bill('2026-04-01', '2'),
            $this->bill('2026-03-02', '3'),
            $this->bill('2026-01-31', '4'),
            $this->bill('2026-01-01', '5'),
        ]);
        self::assertSame(['1.00', '2.00', '3.00', '4.00', '5.00'], array_column($result['buckets'], 'amount'));
        self::assertSame(5, $result['bill_count']);
        self::assertSame('15.00', $result['total_outstanding']);
    }

    public function test_same_bucket_adds_centavos_exactly(): void
    {
        $result = $this->report([$this->bill('2026-04-01', '0.10'), $this->bill('2026-03-31', '0.20')]);
        self::assertSame(['count' => 2, 'amount' => '0.30'], $result['buckets']['1-30']);
    }

    public function test_zero_balances_do_not_inflate_bill_counts(): void
    {
        $result = $this->report([$this->bill('2026-01-01', '0'), $this->bill('2026-04-03', '8')]);
        self::assertSame(1, $result['bill_count']);
        self::assertSame('8.00', $result['buckets']['Current']['amount']);
    }

    public function test_supplied_cutoff_controls_age(): void
    {
        $result = $this->report([$this->bill('2026-01-01', '12')], '2026-01-31');
        self::assertSame('12.00', $result['buckets']['1-30']['amount']);
    }

    public function test_invalid_cutoff_fails_even_without_bills(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->report([], '2026-02-29');
    }

    public function test_missing_due_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->report([['outstanding_balance' => '1']]);
    }

    public function test_negative_balance_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->report([$this->bill('2026-01-01', '-1')]);
    }

    public function test_extra_precision_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->report([$this->bill('2026-01-01', '0.001')]);
    }
}
