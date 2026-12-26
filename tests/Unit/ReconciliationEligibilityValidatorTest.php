<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reconciliation\ReconciliationEligibilityValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ReconciliationEligibilityValidatorTest extends TestCase
{
    private const AMOUNTS = [
        'expected_cash' => '100', 'verified_cash' => '100',
        'expected_ewallet' => '30', 'verified_ewallet' => '30',
        'expected_bank_transfer' => '0', 'verified_bank_transfer' => '0',
    ];

    private const ROW = [
        'provider' => 'Sample', 'reference' => 'A1', 'amount' => '30',
        'verification_date' => '2026-12-01', 'verifier_id' => 6,
    ];

    private function preview(array $changes = [], array $rows = [self::ROW], int $reviewer = 6): array
    {
        return (new ReconciliationEligibilityValidator)->assess(
            3, $reviewer, $changes + self::AMOUNTS, ['ewallet' => $rows]
        );
    }

    public function test_matched_channels_with_complete_details_are_ready_for_review(): void
    {
        self::assertTrue($this->preview()['ready_for_review']);
    }

    public function test_self_review_is_blocked(): void
    {
        $result = $this->preview(reviewer: 3);
        self::assertFalse($result['ready_for_review']);
        self::assertContains('self_reconciliation', $result['issues']);
    }

    public function test_offsetting_variances_still_block_readiness(): void
    {
        $result = $this->preview(['verified_cash' => '90', 'verified_ewallet' => '40'], [
            ['amount' => '40'] + self::ROW,
        ]);
        self::assertSame('0.00', $result['net_variance']);
        self::assertFalse($result['ready_for_review']);
        self::assertSame(['cash.variance', 'ewallet.variance'], $result['issues']);
    }

    public function test_pending_and_discrepant_channels_are_both_reported(): void
    {
        $result = $this->preview(['verified_cash' => '99', 'verified_ewallet' => null]);
        self::assertNull($result['net_variance']);
        self::assertSame(['cash.variance', 'ewallet.pending'], $result['issues']);
    }

    public function test_missing_bank_details_are_flagged(): void
    {
        $result = $this->preview(['expected_bank_transfer' => '5', 'verified_bank_transfer' => '5']);
        self::assertSame(['bank_transfer.verification_details'], $result['issues']);
    }

    public function test_every_noncash_field_is_required(): void
    {
        foreach (array_keys(self::ROW) as $key) {
            $row = self::ROW;
            unset($row[$key]);
            self::assertFalse($this->preview(rows: [$row])['ready_for_review'], $key);
        }
    }

    public function test_invalid_details_are_rejected(): void
    {
        foreach ([
            ['reference' => ' '], ['provider' => ''], ['amount' => '29.99'],
            ['amount' => '30.001'], ['verification_date' => '2026-02-29'], ['verifier_id' => 0],
        ] as $change) {
            self::assertFalse($this->preview(rows: [$change + self::ROW])['ready_for_review']);
        }
    }

    public function test_multiple_receipts_sum_exactly(): void
    {
        $result = $this->preview(rows: [
            ['amount' => '10.01'] + self::ROW,
            ['reference' => 'A2', 'amount' => '19.99'] + self::ROW,
        ]);
        self::assertTrue($result['ready_for_review']);
    }

    public function test_invalid_amount_is_rejected_by_existing_calculator(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->preview(['verified_cash' => '-1']);
    }
}
