<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reconciliation\DiscrepancyClassifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DiscrepancyClassifierTest extends TestCase
{
    private const BASE = [
        'expected_cash' => '100', 'verified_cash' => '100.00',
        'expected_ewallet' => '50', 'verified_ewallet' => '50',
        'expected_bank_transfer' => '0', 'verified_bank_transfer' => '0',
    ];

    private function preview(array $changes = []): array
    {
        return (new DiscrepancyClassifier)->classify($changes + self::BASE);
    }

    public function test_matched_amounts_have_no_monetary_discrepancies(): void
    {
        self::assertSame(['discrepancies' => [], 'pending_channels' => []], $this->preview());
    }

    public function test_shortage_uses_verified_amount_instead_of_declaration(): void
    {
        $result = $this->preview(['verified_cash' => '99.99', 'declared_cash' => '110']);
        self::assertSame([[
            'type' => 'SHORTAGE',
            'payment_method' => 'CASH',
            'expected_amount' => '100.00',
            'actual_amount' => '99.99',
            'variance' => '-0.01',
        ]], $result['discrepancies']);
    }

    public function test_bank_overage_preserves_centavos(): void
    {
        $row = $this->preview(['verified_bank_transfer' => '0.01'])['discrepancies'][0];
        self::assertSame('OVERAGE', $row['type']);
        self::assertSame('BANK_TRANSFER', $row['payment_method']);
        self::assertSame('0.01', $row['variance']);
    }

    public function test_equal_and_opposite_differences_are_preserved(): void
    {
        $rows = $this->preview(['verified_cash' => '90', 'verified_ewallet' => '60'])['discrepancies'];
        self::assertSame(['SHORTAGE', 'OVERAGE'], array_column($rows, 'type'));
        self::assertSame(['CASH', 'EWALLET'], array_column($rows, 'payment_method'));
    }

    public function test_pending_is_separate_from_verified_zero(): void
    {
        $result = $this->preview(['verified_cash' => null, 'verified_ewallet' => '0']);
        self::assertSame(['CASH'], $result['pending_channels']);
        self::assertSame(['-50.00'], array_column($result['discrepancies'], 'variance'));
    }

    public function test_negative_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->preview(['verified_cash' => '-1']);
    }

    public function test_missing_field_is_rejected(): void
    {
        $amounts = self::BASE;
        unset($amounts['verified_bank_transfer']);
        $this->expectException(InvalidArgumentException::class);
        (new DiscrepancyClassifier)->classify($amounts);
    }
}
