<?php

namespace App\Services\Billing;

use App\Support\DecimalAmount;
use InvalidArgumentException;

final class BillBalanceService
{
    /**
     * Calculate the adjusted bill:
     * Original amount + debit adjustments - credit adjustments.
     */
    public function calculateAdjustedBill(
        string $originalAmount,
        string $debitAdjustments,
        string $creditAdjustments
    ): string {
        $this->validateAmounts(
            $originalAmount,
            $debitAdjustments,
            $creditAdjustments
        );

        return DecimalAmount::subtract(
            DecimalAmount::add($originalAmount, $debitAdjustments),
            $creditAdjustments
        );
    }

    /**
     * Calculate outstanding balance:
     * max(0, adjusted bill - effective settlement).
     */
    public function calculateOutstandingBalance(
        string $adjustedBill,
        string $effectiveSettlement
    ): string {
        $this->validateAmounts(
            $adjustedBill,
            $effectiveSettlement
        );

        $outstanding = DecimalAmount::subtract(
            $adjustedBill,
            $effectiveSettlement
        );

        if (DecimalAmount::compare($outstanding, '0') < 0) {
            return '0';
        }

        return $outstanding;
    }

    /**
     * Reject negative monetary inputs.
     */
    private function validateAmounts(string ...$amounts): void
    {
        foreach ($amounts as $amount) {
            if (DecimalAmount::compare($amount, '0') < 0) {
                throw new InvalidArgumentException(
                    'Bill balance amounts cannot be negative.'
                );
            }
        }
    }
}
