<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\CollectionEfficiencyCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CollectionEfficiencyCalculatorTest extends TestCase
{
    private function bill(string $payable, string $settled): array
    {
        return ['net_payable' => $payable, 'effective_settlement' => $settled];
    }

    public function test_zero_denominator_is_unavailable(): void
    {
        $calculator = new CollectionEfficiencyCalculator;
        self::assertNull($calculator->percentage([]));
        self::assertNull($calculator->percentage([$this->bill('0', '12')]));
    }

    public function test_unpaid_and_fully_paid_are_distinct(): void
    {
        $calculator = new CollectionEfficiencyCalculator;
        self::assertSame('0.00', $calculator->percentage([$this->bill('10', '0')]));
        self::assertSame('100.00', $calculator->percentage([$this->bill('10', '10')]));
    }

    public function test_excess_is_capped_per_bill_before_summing(): void
    {
        $rows = [$this->bill('100', '150'), $this->bill('100', '50')];
        self::assertSame('75.00', (new CollectionEfficiencyCalculator)->percentage($rows));
    }

    public function test_ratio_uses_totals_instead_of_averaging_percentages(): void
    {
        $rows = [$this->bill('100', '100'), $this->bill('300', '0')];
        self::assertSame('25.00', (new CollectionEfficiencyCalculator)->percentage($rows));
    }

    public function test_rounds_half_up_only_at_the_end(): void
    {
        $calculator = new CollectionEfficiencyCalculator;
        self::assertSame('3.13', $calculator->percentage([$this->bill('0.32', '0.01')]));
        self::assertSame('33.33', $calculator->percentage([$this->bill('3', '1')]));
    }

    public function test_missing_settlement_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CollectionEfficiencyCalculator)->percentage([['net_payable' => '1']]);
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        foreach (['-1', '0.001', '1e2', 0.5, null] as $value) {
            try {
                (new CollectionEfficiencyCalculator)->percentage([
                    ['net_payable' => $value, 'effective_settlement' => '0'],
                ]);
                self::fail('Invalid payable accepted');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('net_payable', $exception->getMessage());
            }
        }
    }
}
