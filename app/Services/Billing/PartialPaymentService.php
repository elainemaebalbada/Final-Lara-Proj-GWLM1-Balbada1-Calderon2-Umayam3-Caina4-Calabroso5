<?php

namespace App\Services\Billing;

use InvalidArgumentException;

final class PartialPaymentService
{
    public function __construct(
        private readonly BillBalanceService $balanceService
    ) {
    }

    /**
     * Calculate the result of applying a payment to a bill.
     *
     * This is a calculation-only service.
     * It does not update database records.
     */
    public function apply(
        string $billNumber,
        string $currentOutstandingBalance,
        string $paymentAmount
    ): array {
        if (trim($billNumber) === '') {
            throw new InvalidArgumentException(
                'Bill number is required.'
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

        $newBalance = $this->balanceService->calculateOutstandingBalance(
            $currentOutstandingBalance,
            $paymentAmount
        );

        $effectivePayment = \App\Support\DecimalAmount::subtract(
            $currentOutstandingBalance,
            $newBalance
        );

        $unappliedAmount = \App\Support\DecimalAmount::subtract(
            $paymentAmount,
            $effectivePayment
        );

        return [
            'bill_number' => $billNumber,
            'previous_balance' => $currentOutstandingBalance,
            'payment_amount' => $paymentAmount,
            'applied_amount' => $effectivePayment,
            'remaining_balance' => $newBalance,
            'unapplied_amount' => $unappliedAmount,
            'is_partially_paid' =>
                \App\Support\DecimalAmount::compare($newBalance, '0') > 0
                && \App\Support\DecimalAmount::compare($effectivePayment, '0') > 0,
            'is_fully_settled' =>
                \App\Support\DecimalAmount::compare($newBalance, '0') === 0,
        ];
    }
}
