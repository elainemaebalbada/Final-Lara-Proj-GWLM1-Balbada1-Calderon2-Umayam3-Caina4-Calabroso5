<?php

namespace App\Services\Billing;

use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\DecimalAmount;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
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
     * Authoritative current or historical posted balance. All financial
     * documents are read from persistence, never from client totals.
     * Mutating callers must hold the connection-first financial locks.
     * Historical reservation availability is deliberately not inferred from
     * today's refund state; only completed refund events affect settlement.
     */
    public function calculate(Bill|int $bill, ?CarbonImmutable $asOf = null): array
    {
        $id = $bill instanceof Bill ? $bill->id : $bill;
        $bill = Bill::query()->with([
            'adjustments',
            'paymentAllocations.payment.reversal',
            'paymentAllocations.payment.allocations.bill',
            'paymentAllocations.refundAllocations.refund.allocations.paymentAllocation',
        ])->findOrFail($id);

        $cutoff = $asOf?->utc() ?? CarbonImmutable::now('UTC');
        $zero = BigDecimal::zero()->toScale(2);
        $original = $this->decimal($bill->total_amount);
        $debits = $credits = $gross = $completed = $reserved = $zero;
        $effective = $bill->issued_at !== null
            && $bill->issued_at->lessThanOrEqualTo($cutoff)
            && in_array($bill->issue_status, [Bill::STATUS_ISSUED, Bill::STATUS_CANCELLED], true)
            && ($bill->cancelled_at === null || $bill->cancelled_at->greaterThan($cutoff));

        foreach ($bill->adjustments as $adjustment) {
            if ($adjustment->executed_at->greaterThan($cutoff)) {
                continue;
            }
            if (! in_array($adjustment->type, [BillingAdjustment::TYPE_DEBIT, BillingAdjustment::TYPE_CREDIT], true)) {
                $this->inconsistent('Unknown adjustment type.');
            }
            $amount = $this->decimal($adjustment->amount, true);
            if ($adjustment->type === BillingAdjustment::TYPE_DEBIT) {
                $debits = $debits->plus($amount);
            } else {
                $credits = $credits->plus($amount);
            }
        }

        foreach ($bill->paymentAllocations as $allocation) {
            $payment = $allocation->payment;
            if ($payment === null
                || (int) $payment->service_connection_id !== (int) $bill->service_connection_id
                || (int) $payment->ownership_version !== (int) $bill->ownership_version
                || ! in_array($payment->status, [Payment::STATUS_RECORDED, Payment::STATUS_REVERSED], true)) {
                $this->inconsistent('Payment allocation crosses a connection or ownership boundary.');
            }
            if ($payment->received_at->greaterThan($cutoff)) {
                continue;
            }
            $paymentTotal = $zero;
            foreach ($payment->allocations as $paymentLink) {
                if ($paymentLink->bill === null
                    || (int) $paymentLink->bill->service_connection_id !== (int) $payment->service_connection_id
                    || (int) $paymentLink->bill->ownership_version !== (int) $payment->ownership_version) {
                    $this->inconsistent('Payment allocation crosses a connection or ownership boundary.');
                }
                $paymentTotal = $paymentTotal->plus($this->decimal($paymentLink->amount, true));
            }
            if ($paymentTotal->compareTo($this->decimal($payment->amount, true)) !== 0) {
                $this->inconsistent('Payment amount does not equal its allocations.');
            }
            $reversal = $payment->reversal;
            if (($payment->status === Payment::STATUS_REVERSED) !== ($reversal !== null)
                || ($reversal !== null && ($this->decimal($reversal->amount)->compareTo($this->decimal($payment->amount)) !== 0
                    || $reversal->executed_at->lessThan($payment->received_at)))) {
                $this->inconsistent('Payment reversal does not match the original payment.');
            }
            $reversed = $reversal !== null && $reversal->executed_at->lessThanOrEqualTo($cutoff);
            $allocated = $this->decimal($allocation->amount, true);
            $allocationCompleted = $allocationReserved = $zero;

            foreach ($allocation->refundAllocations as $link) {
                $refund = $link->refund;
                if ($refund === null || (int) $refund->payment_id !== (int) $payment->id
                    || ! in_array($refund->status, [
                        Refund::STATUS_PENDING_APPROVAL, Refund::STATUS_APPROVED, Refund::STATUS_COMPLETED,
                        Refund::STATUS_REJECTED, Refund::STATUS_CANCELLED,
                    ], true)) {
                    $this->inconsistent('Refund allocation does not belong to its original payment.');
                }

                $refundTotal = $zero;
                foreach ($refund->allocations as $refundLink) {
                    if ($refundLink->paymentAllocation === null
                        || (int) $refundLink->paymentAllocation->payment_id !== (int) $payment->id) {
                        $this->inconsistent('Refund allocation does not belong to its original payment.');
                    }
                    $refundTotal = $refundTotal->plus($this->decimal($refundLink->amount, true));
                }
                if ($refundTotal->compareTo($this->decimal($refund->amount, true)) !== 0) {
                    $this->inconsistent('Refund amount does not equal its allocations.');
                }

                $amount = $this->decimal($link->amount, true);
                if ($refund->status === Refund::STATUS_COMPLETED) {
                    if ($refund->processed_at === null || $refund->processed_at->lessThan($payment->received_at)) {
                        $this->inconsistent('Completed refund has invalid disbursement evidence.');
                    }
                    if ($refund->processed_at->lessThanOrEqualTo($cutoff)) {
                        $allocationCompleted = $allocationCompleted->plus($amount);
                    }
                } elseif ($asOf === null && in_array($refund->status, [Refund::STATUS_PENDING_APPROVAL, Refund::STATUS_APPROVED], true)) {
                    $allocationReserved = $allocationReserved->plus($amount);
                }
            }

            if ($allocationCompleted->plus($allocationReserved)->compareTo($allocated) > 0
                || ($reversed && (! $allocationCompleted->isZero() || ! $allocationReserved->isZero()))) {
                $this->inconsistent('Refunds exceed the allocation or conflict with a reversal.');
            }

            if (! $reversed) {
                $gross = $gross->plus($allocated);
                $completed = $completed->plus($allocationCompleted);
                $reserved = $reserved->plus($allocationReserved);
            }
        }

        $adjusted = $original->plus($debits)->minus($credits);
        $settled = $gross->minus($completed);
        if ($adjusted->isNegative() || $settled->isNegative()) {
            $this->inconsistent('Adjusted payable or effective settlement is negative.');
        }
        if ($settled->compareTo($original->plus($debits)) > 0) {
            $this->inconsistent('Settlement exceeds payable before credits; ordinary overpayment is not allowed.');
        }

        if (! $effective) {
            // A draft, not-yet-issued or cancelled bill is not collectible.
            if (! $settled->isZero() || ! $reserved->isZero()) {
                $this->inconsistent('A non-effective bill has effective settlement or reserved refunds.');
            }
            $outstanding = $excess = $zero;
            $status = null;
        } else {
            $difference = $adjusted->minus($settled);
            $outstanding = $difference->isPositive() ? $difference : $zero;
            $excess = $difference->isNegative() ? $difference->negated() : $zero;
            $status = $outstanding->isZero() ? 'PAID' : ($settled->isZero() ? 'UNPAID' : 'PARTIALLY_PAID');
            if ($reserved->compareTo($excess) > 0) {
                $this->inconsistent('Refund reservations exceed current correction-created excess.');
            }
        }

        return [
            'bill_id' => $bill->id,
            'bill_number' => $bill->number,
            'billing_period' => $bill->billing_period->format('Y-m-d'),
            'issued_at' => $bill->issued_at?->utc()->format('Y-m-d H:i:s'),
            'due_date' => $bill->due_date?->format('Y-m-d'),
            'meter_number' => $bill->meter_number,
            'ownership_version' => (int) $bill->ownership_version,
            'owner_snapshot' => $bill->owner_snapshot,
            'address_snapshot' => $bill->address_snapshot,
            'effective' => $effective,
            'original_amount' => (string) $original,
            'debit_adjustments' => (string) $debits,
            'credit_adjustments' => (string) $credits,
            'adjusted_payable' => (string) $adjusted,
            'gross_allocations' => (string) $gross,
            'completed_refunds' => (string) $completed,
            'effective_settlement' => (string) $settled,
            'outstanding_balance' => (string) $outstanding,
            'excess_settlement' => (string) $excess,
            'reserved_refunds' => $asOf === null ? (string) $reserved : null,
            'refundable_excess' => $asOf === null ? (string) $excess->minus($reserved) : null,
            'settlement_status' => $status,
            'is_overdue' => $effective && $outstanding->isPositive() && $bill->due_date !== null
                && $bill->due_date->format('Y-m-d') < $cutoff->setTimezone('Asia/Manila')->toDateString(),
        ];
    }

    /** Ordered consistently with the approved FIFO payment rule. */
    public function getOutstandingBills(int $connectionId, int $ownershipVersion, ?CarbonImmutable $asOf = null): array
    {
        return Bill::query()
            ->where('service_connection_id', $connectionId)
            ->where('ownership_version', $ownershipVersion)
            ->whereIn('issue_status', [Bill::STATUS_ISSUED, Bill::STATUS_CANCELLED])
            ->orderBy('billing_period')->orderBy('issued_at')->orderBy('number')
            ->pluck('id')
            ->map(fn ($id) => $this->calculate((int) $id, $asOf))
            ->filter(fn ($balance) => $balance['effective'] && $balance['outstanding_balance'] !== '0.00')
            ->values()->all();
    }

    private function decimal(string $value, bool $positive = false): BigDecimal
    {
        $amount = BigDecimal::of($value)->toScale(2);
        if ($amount->isNegative() || ($positive && $amount->isZero())) {
            $this->inconsistent('A financial record contains an invalid amount.');
        }

        return $amount;
    }

    private function inconsistent(string $message): never
    {
        throw ValidationException::withMessages(['balance' => $message.' Review financial records before continuing.']);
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
