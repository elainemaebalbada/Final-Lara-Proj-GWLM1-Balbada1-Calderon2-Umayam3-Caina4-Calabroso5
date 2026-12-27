<?php

namespace App\Services\Billing;

use App\Support\DecimalAmount;
use InvalidArgumentException;

final class FullSettlementService
{
    /**
     * Calculate full settlement of a bill.
     *
     * Calculation only. No database records are modified.
     */
    public function settle(
        string $billNumber,
        string $outstandingBalance,
        string $paymentAmount
    ): array {
        if (trim($billNumber) === '') {
            throw new InvalidArgumentException(
                'Bill number is required.'
            );
        }

        if (
            !preg_match('/^\d+(\.\d{1,2})?$/', $outstandingBalance) ||
            !preg_match('/[1-9]/', $outstandingBalance)
        ) {
            throw new InvalidArgumentException(
                'Outstanding balance must be greater than zero and have up to two decimal places.'
            );
        }

        if (
            !preg_match('/^\d+(\.\d{1,2})?$/', $paymentAmount) ||
            !preg_match('/[1-9]/', $paymentAmount)
        ) {
            throw new InvalidArgumentException(
                'Payment amount must be greater than zero and have up to two decimal places.'
            );
        }

        if (
            DecimalAmount::compare(
                $paymentAmount,
                $outstandingBalance
            ) < 0
        ) {
            throw new InvalidArgumentException(
                'Payment amount is insufficient for full settlement.'
            );
        }

        $unappliedAmount = DecimalAmount::subtract(
            $paymentAmount,
            $outstandingBalance
        );

        return [
            'bill_number' => $billNumber,
            'previous_balance' => $outstandingBalance,
            'payment_amount' => $paymentAmount,
            'settled_amount' => $outstandingBalance,
            'remaining_balance' => DecimalAmount::subtract(
                $outstandingBalance,
                $outstandingBalance
            ),
            'unapplied_amount' => $unappliedAmount,
            'is_fully_settled' => true,
        ];
    }
}
