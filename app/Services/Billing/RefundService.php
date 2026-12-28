<?php

namespace App\Services\Billing;

use App\Support\DecimalAmount;
use DateTimeImmutable;
use InvalidArgumentException;

final class RefundService
{
    /** Persisted entitlement; the legacy pure helpers below remain available. */
    public function calculateEntitlement(int $paymentId, int $adjustmentId): array
    {
        return app(RefundWorkflowService::class)->calculateEntitlement($paymentId, $adjustmentId);
    }

    /**
     * Prepare a refund record without modifying the original payment.
     */
    public function create(
        array $payment,
        string $refundAmount,
        string $reason,
        string $refundedAt,
        ?int $refundedBy = null,
        string $previouslyRefundedAmount = '0.00'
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
            $refundAmount,
            'Refund amount'
        );

        $this->validateNonNegativeAmount(
            $previouslyRefundedAmount,
            'Previously refunded amount'
        );

        $totalRefunded = DecimalAmount::add(
            $previouslyRefundedAmount,
            $refundAmount
        );

        if (
            DecimalAmount::compare(
                $totalRefunded,
                $payment['amount']
            ) > 0
        ) {
            throw new InvalidArgumentException(
                'Total refund amount cannot exceed the original payment.'
            );
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException(
                'Refund reason is required.'
            );
        }

        try {
            $date = new DateTimeImmutable($refundedAt);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException(
                'Invalid refund date.',
                previous: $exception
            );
        }

        if ($date->format('Y-m-d H:i:s') !== $refundedAt) {
            throw new InvalidArgumentException(
                'Refund date must use YYYY-MM-DD HH:MM:SS format.'
            );
        }

        return [
            'payment_reference' => $payment['reference_number'] ?? null,
            'bill_number' => $payment['bill_number'],
            'refund_amount' => $refundAmount,
            'previously_refunded_amount' => $previouslyRefundedAmount,
            'total_refunded_amount' => $totalRefunded,
            'remaining_refundable_amount' => DecimalAmount::subtract(
                $payment['amount'],
                $totalRefunded
            ),
            'reason' => trim($reason),
            'refunded_at' => $refundedAt,
            'refunded_by' => $refundedBy,
        ];
    }

    /**
     * Allocate a refund across bills in the exact order supplied.
     *
     * Each item must contain:
     * - bill_number
     * - paid_amount
     *
     * previously_refunded_amount is optional and defaults to 0.00.
     */
    public function allocate(
        string $refundAmount,
        array $billAllocations
    ): array {
        $this->validatePositiveAmount(
            $refundAmount,
            'Refund amount'
        );

        $remaining = $refundAmount;
        $allocations = [];
        $seenBillNumbers = [];

        foreach ($billAllocations as $bill) {
            if (
                !is_array($bill) ||
                !isset($bill['bill_number']) ||
                !is_string($bill['bill_number']) ||
                trim($bill['bill_number']) === '' ||
                !isset($bill['paid_amount']) ||
                !is_string($bill['paid_amount'])
            ) {
                throw new InvalidArgumentException(
                    'Each allocation must contain a bill number and paid amount.'
                );
            }

            $billNumber = $bill['bill_number'];

            if (isset($seenBillNumbers[$billNumber])) {
                throw new InvalidArgumentException(
                    'Duplicate bill numbers are not allowed.'
                );
            }

            $seenBillNumbers[$billNumber] = true;

            $paidAmount = $bill['paid_amount'];
            $previouslyRefunded = $bill['previously_refunded_amount'] ?? '0.00';

            $this->validateNonNegativeAmount(
                $paidAmount,
                'Paid amount'
            );

            $this->validateNonNegativeAmount(
                $previouslyRefunded,
                'Previously refunded amount'
            );

            if (
                DecimalAmount::compare(
                    $previouslyRefunded,
                    $paidAmount
                ) > 0
            ) {
                throw new InvalidArgumentException(
                    'Previously refunded amount cannot exceed paid amount.'
                );
            }

            $refundable = DecimalAmount::subtract(
                $paidAmount,
                $previouslyRefunded
            );

            if (
                DecimalAmount::compare($remaining, '0') <= 0 ||
                DecimalAmount::compare($refundable, '0') <= 0
            ) {
                continue;
            }

            $allocated = DecimalAmount::compare(
                $remaining,
                $refundable
            ) >= 0
                ? $refundable
                : $remaining;

            $remaining = DecimalAmount::subtract(
                $remaining,
                $allocated
            );

            $allocations[] = [
                'bill_number' => $billNumber,
                'refund_amount' => $allocated,
                'remaining_refundable_amount' => DecimalAmount::subtract(
                    $refundable,
                    $allocated
                ),
            ];
        }

        return [
            'allocations' => $allocations,
            'unapplied_amount' => $remaining,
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
