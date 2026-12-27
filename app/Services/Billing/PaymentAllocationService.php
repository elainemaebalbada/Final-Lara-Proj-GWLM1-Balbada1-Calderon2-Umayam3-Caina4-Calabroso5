<?php

namespace App\Services\Billing;

use App\Support\DecimalAmount;
use InvalidArgumentException;

final class PaymentAllocationService
{
    /**
     * Allocate a payment across bills in the exact order supplied.
     *
     * Each bill must contain:
     * - bill_number: string
     * - outstanding_balance: decimal string
     *
     * This method performs calculations only.
     * It does not save or update database records.
     */
    public function allocate(string $paymentAmount, array $bills): array
    {
        $this->validateAmount($paymentAmount, false);

        $remaining = $paymentAmount;
        $allocations = [];
        $seenBillNumbers = [];

        foreach ($bills as $bill) {
            if (
                !is_array($bill) ||
                !isset($bill['bill_number']) ||
                !is_string($bill['bill_number']) ||
                trim($bill['bill_number']) === '' ||
                !array_key_exists('outstanding_balance', $bill) ||
                !is_string($bill['outstanding_balance'])
            ) {
                throw new InvalidArgumentException(
                    'Each bill must contain a bill number and decimal-string outstanding balance.'
                );
            }

            $billNumber = $bill['bill_number'];
            $balance = $bill['outstanding_balance'];

            if (isset($seenBillNumbers[$billNumber])) {
                throw new InvalidArgumentException(
                    'Duplicate bill numbers are not allowed in one allocation.'
                );
            }

            $seenBillNumbers[$billNumber] = true;

            $this->validateAmount($balance, true);

            if (
                DecimalAmount::compare($remaining, '0') <= 0 ||
                DecimalAmount::compare($balance, '0') <= 0
            ) {
                continue;
            }

            $allocated = DecimalAmount::compare($remaining, $balance) >= 0
                ? $balance
                : $remaining;

            $remaining = DecimalAmount::subtract($remaining, $allocated);

            $allocations[] = [
                'bill_number' => $billNumber,
                'allocated_amount' => $allocated,
                'remaining_balance' => DecimalAmount::subtract(
                    $balance,
                    $allocated
                ),
            ];
        }

        return [
            'allocations' => $allocations,
            'unapplied_amount' => $remaining,
        ];
    }

    private function validateAmount(string $amount, bool $allowZero): void
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException(
                'Amounts must be valid decimal strings with up to two decimal places.'
            );
        }

        $comparison = DecimalAmount::compare($amount, '0');

        if ($comparison < 0 || (!$allowZero && $comparison === 0)) {
            throw new InvalidArgumentException(
                $allowZero
                    ? 'Bill balance cannot be negative.'
                    : 'Payment amount must be greater than zero.'
            );
        }
    }
}
