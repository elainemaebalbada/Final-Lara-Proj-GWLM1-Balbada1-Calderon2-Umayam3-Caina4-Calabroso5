<?php

namespace App\Services\Billing;

use App\Support\DecimalAmount;
use DateTimeImmutable;
use InvalidArgumentException;

final class PaymentReversalService
{
    /**
     * Prepare a payment reversal record without modifying
     * the original payment or saving anything to the database.
     */
    public function reverse(
        array $payment,
        string $reversalAmount,
        string $reason,
        string $reversedAt,
        ?int $reversedBy = null,
        string $previouslyReversedAmount = '0.00'
    ): array {
        foreach (['bill_number', 'amount'] as $field) {
            if (!isset($payment[$field])) {
                throw new InvalidArgumentException(
                    "Payment is missing required field: {$field}."
                );
            }
        }

        if (
            !is_string($payment['bill_number']) ||
            trim($payment['bill_number']) === ''
        ) {
            throw new InvalidArgumentException(
                'Payment bill number is required.'
            );
        }

        $this->validatePositiveAmount(
            $payment['amount'],
            'Original payment amount'
        );

        $this->validatePositiveAmount(
            $reversalAmount,
            'Reversal amount'
        );

        $this->validateNonNegativeAmount(
            $previouslyReversedAmount,
            'Previously reversed amount'
        );

        $totalReversed = DecimalAmount::add(
            $previouslyReversedAmount,
            $reversalAmount
        );

        if (
            DecimalAmount::compare(
                $totalReversed,
                $payment['amount']
            ) > 0
        ) {
            throw new InvalidArgumentException(
                'Total reversal amount cannot exceed the original payment.'
            );
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException(
                'Reversal reason is required.'
            );
        }

        try {
            $date = new DateTimeImmutable($reversedAt);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException(
                'Invalid reversal date.',
                previous: $exception
            );
        }

        if ($date->format('Y-m-d H:i:s') !== $reversedAt) {
            throw new InvalidArgumentException(
                'Reversal date must use YYYY-MM-DD HH:MM:SS format.'
            );
        }

        return [
            'payment_reference' => $payment['reference_number'] ?? null,
            'bill_number' => $payment['bill_number'],
            'reversal_amount' => $reversalAmount,
            'previously_reversed_amount' => $previouslyReversedAmount,
            'total_reversed_amount' => $totalReversed,
            'remaining_reversible_amount' => DecimalAmount::subtract(
                $payment['amount'],
                $totalReversed
            ),
            'reason' => trim($reason),
            'reversed_at' => $reversedAt,
            'reversed_by' => $reversedBy,
        ];
    }

    private function validatePositiveAmount(
        mixed $amount,
        string $field
    ): void {
        if (
            !is_string($amount) ||
            !preg_match('/^\d+(\.\d{1,2})?$/', $amount) ||
            !preg_match('/[1-9]/', $amount)
        ) {
            throw new InvalidArgumentException(
                "{$field} must be greater than zero and have up to two decimal places."
            );
        }
    }

    private function validateNonNegativeAmount(
        mixed $amount,
        string $field
    ): void {
        if (
            !is_string($amount) ||
            !preg_match('/^\d+(\.\d{1,2})?$/', $amount)
        ) {
            throw new InvalidArgumentException(
                "{$field} must be a valid non-negative decimal amount."
            );
        }
    }
}
