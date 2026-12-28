<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reconciliation\ChannelVarianceCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ChannelVarianceCalculatorTest extends TestCase
{
    private const BASE = [
        'expected_cash' => '1000.00', 'verified_cash' => '1000',
        'expected_ewallet' => '500', 'verified_ewallet' => '500.0',
        'expected_bank_transfer' => '0', 'verified_bank_transfer' => '0.00',
    ];

    private function calculate(array $changes = []): array
    {
        return (new ChannelVarianceCalculator)->calculate($changes + self::BASE);
    }

    public function test_all_amounts_match_even_with_different_decimal_formats(): void
    {
        $result = $this->calculate(['declared_cash' => '999']);
        self::assertTrue($result['all_amounts_match']);
        self::assertSame('0.00', $result['net_variance']);
    }

    public function test_offsetting_discrepancies_do_not_match(): void
    {
        $result = $this->calculate(['verified_cash' => '900', 'verified_ewallet' => '600']);
        self::assertSame([
            'cash' => '-100.00', 'ewallet' => '100.00', 'bank_transfer' => '0.00',
        ], $result['variances']);
        self::assertSame('0.00', $result['net_variance']);
        self::assertFalse($result['all_amounts_match']);
    }

    public function test_pending_verification_keeps_other_differences_visible(): void
    {
        $result = $this->calculate(['verified_cash' => null, 'verified_ewallet' => '499.99']);
        self::assertNull($result['variances']['cash']);
        self::assertSame('-0.01', $result['variances']['ewallet']);
        self::assertNull($result['net_variance']);
        self::assertFalse($result['all_amounts_match']);
    }

    public function test_maximum_bank_amount_preserves_one_cent_difference(): void
    {
        $result = $this->calculate([
            'expected_bank_transfer' => '999999999999.98',
            'verified_bank_transfer' => '999999999999.99',
        ]);
        self::assertSame('0.01', $result['net_variance']);
        self::assertFalse($result['all_amounts_match']);
    }

    public function test_missing_field_is_rejected(): void
    {
        $input = self::BASE;
        unset($input['verified_bank_transfer']);
        $this->expectException(InvalidArgumentException::class);
        (new ChannelVarianceCalculator)->calculate($input);
    }

    public function test_invalid_amounts_are_rejected_without_rounding(): void
    {
        foreach (['-1', '1.001', '1000000000000', '1e3', '', null, 0.1] as $value) {
            try {
                $this->calculate(['expected_cash' => $value]);
                self::fail('Invalid amount accepted');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('expected_cash', $exception->getMessage());
            }
        }
    }
}
