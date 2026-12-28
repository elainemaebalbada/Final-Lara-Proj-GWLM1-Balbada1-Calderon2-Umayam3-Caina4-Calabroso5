<?php

namespace App\Services\Billing;

use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use App\Support\ReceiptNumber;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use DateTimeImmutable;
use InvalidArgumentException;

final class ReceiptService
{
    /**
     * Issue the first receipt inside the same authorized payment transaction.
     * The caller holds the connection-first financial locks. Replacement
     * receipts and reprints are separate workflows.
     */
    public function issue(Payment $payment, User $actor, CarbonImmutable $time): Receipt
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Receipt issuance requires an open payment transaction.');
        }

        $payment = Payment::query()->with('allocations.bill')->findOrFail($payment->id);
        $actor = User::query()->findOrFail($actor->id);
        abort_unless($actor->isActive() && ! $actor->requiresPasswordChange()
            && ($actor->isCollector() || $actor->isAdmin())
            && (int) $actor->id === (int) $payment->received_by, 403);

        if ($payment->status !== Payment::STATUS_RECORDED || $payment->receipts()->exists()) {
            throw ValidationException::withMessages(['receipt' => 'The payment is not eligible for an original receipt.']);
        }

        $total = BigDecimal::zero()->toScale(2);
        $allocations = [];
        foreach ($payment->allocations as $allocation) {
            $bill = $allocation->bill;
            $amount = BigDecimal::of($allocation->amount)->toScale(2);
            if ($bill === null || $bill->issue_status !== \App\Models\Bill::STATUS_ISSUED
                || (int) $bill->service_connection_id !== (int) $payment->service_connection_id
                || (int) $bill->ownership_version !== (int) $payment->ownership_version
                || ! $amount->isPositive()) {
                throw ValidationException::withMessages(['receipt' => 'Receipt allocation evidence is invalid.']);
            }

            $total = $total->plus($amount);
            $allocations[] = [
                'bill_id' => $bill->id,
                'bill_number' => $bill->number,
                'billing_period' => $bill->billing_period->format('Y-m-d'),
                'meter_number' => $bill->meter_number,
                'amount' => $allocation->amount,
                'allocation_order' => $allocation->allocation_order,
            ];
        }

        if ($allocations === [] || $total->compareTo(BigDecimal::of($payment->amount)) !== 0) {
            throw ValidationException::withMessages(['receipt' => 'Payment amount does not equal its allocations.']);
        }

        $number = app(FinancialNumberService::class)->nextReceipt($time);

        return $payment->receipts()->create([
            'number' => $number,
            'issued_by' => $actor->id,
            'issued_at' => $time->utc(),
            'snapshot' => [
                'receipt_number' => $number,
                'payment_number' => $payment->number,
                'payer_name' => $payment->payer_snapshot['full_name'],
                'payer_snapshot' => $payment->payer_snapshot,
                'meter_number' => $payment->meter_number,
                'ownership_version' => $payment->ownership_version,
                'issued_at' => $time->utc()->format('Y-m-d H:i:s'),
                'amount' => $payment->amount,
                'method' => $payment->method,
                'payment_provider' => $payment->payment_provider,
                'external_reference' => $payment->external_reference,
                'cash_tender' => $payment->cash_tender,
                'cash_change' => $payment->cash_change,
                'issued_by' => $actor->full_name,
                'issuer_designation' => $actor->role_label,
                'allocations' => $allocations,
                'notice' => 'Academic payment acknowledgement; not a tax invoice.',
            ],
            'status' => Receipt::STATUS_VALID,
        ]);
    }

    public function generate(
        array $payment,
        int $year,
        int $sequence,
        string $issuedAt,
        ?int $issuedBy = null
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
                'Payment bill number must be a non-empty string.'
            );
        }

        if (
            !is_string($payment['amount']) ||
            !preg_match('/^\d+(\.\d{1,2})?$/', $payment['amount']) ||
            (float) $payment['amount'] <= 0
        ) {
            throw new InvalidArgumentException(
                'Payment amount must be a positive decimal amount.'
            );
        }

        try {
            $date = new DateTimeImmutable($issuedAt);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException(
                'Invalid receipt issue date.',
                previous: $exception
            );
        }

        if ($date->format('Y-m-d H:i:s') !== $issuedAt) {
            throw new InvalidArgumentException(
                'Receipt issue date must use YYYY-MM-DD HH:MM:SS format.'
            );
        }

        return [
            'receipt_number' => ReceiptNumber::generate($year, $sequence),
            'payment_reference' => $payment['reference_number'] ?? null,
            'bill_number' => $payment['bill_number'],
            'amount' => $payment['amount'],
            'issued_at' => $issuedAt,
            'issued_by' => $issuedBy,
        ];
    }
}
