<?php

namespace App\Services\Billing;

use App\Enums\CorrectionStatus;
use App\Enums\ReadingStatus;
use App\Models\Bill;
use App\Models\BillMeterReading;
use App\Models\MeterReading;
use App\Models\BillingAdjustment;
use App\Models\CorrectionRequest;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CorrectionService;
use App\Services\Reconciliation\ReconciliationService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Approved actions only: never overwrite issued amounts, allocations or snapshots. */
final class FinancialCorrectionService
{
    public const ADJUSTMENT = 'BILLING_ADJUSTMENT';
    public const REVERSAL = 'PAYMENT_REVERSAL';
    public const CANCELLATION = 'BILL_CANCELLATION';

    public function __construct(
        private readonly FinancialWorkflowSupport $guard,
        private readonly FinancialNumberService $numbers,
        private readonly BillBalanceService $balances,
        private readonly AuditService $audit,
    ) {}

    public static function supports(CorrectionRequest $request): bool
    {
        return match ($request->correction_type) {
            self::ADJUSTMENT, self::CANCELLATION => $request->entity_type === 'bills',
            self::REVERSAL => $request->entity_type === 'payments',
            default => false,
        };
    }

    public function requestAdjustment(User $actor, int $billId, string $correctedPayable, string $reason, ?string $ipAddress = null): CorrectionRequest
    {
        return $this->submit($actor, 'bills', $billId, self::ADJUSTMENT, ['corrected_payable' => $this->guard->money($correctedPayable, true)], $reason, $ipAddress);
    }

    public function requestReversal(User $actor, int $paymentId, string $reason, ?string $ipAddress = null): CorrectionRequest
    {
        return $this->submit($actor, 'payments', $paymentId, self::REVERSAL, ['reverse_full_payment' => true], $reason, $ipAddress);
    }

    public function requestCancellation(User $actor, int $billId, string $reason, ?string $ipAddress = null): CorrectionRequest
    {
        return $this->submit($actor, 'bills', $billId, self::CANCELLATION, ['cancel_bill' => true], $reason, $ipAddress);
    }

    private function submit(User $actor, string $entity, int $id, string $type, array $changes, string $reason, ?string $ipAddress): CorrectionRequest
    {
        return DB::transaction(function () use ($actor, $entity, $id, $type, $changes, $reason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector', 'treasurer');
            $connection = $this->connectionId($entity, $id);
            $revision = $this->guard->lockConnection($connection);
            $original = $this->snapshot($entity, $id, $type, $changes, $revision);
            if (CorrectionRequest::query()->where('entity_type', $entity)->where('entity_key', (string) $id)
                ->whereIn('correction_type', [self::ADJUSTMENT, self::CANCELLATION, self::REVERSAL])
                ->whereIn('status', [CorrectionStatus::PENDING->value, CorrectionStatus::APPROVED->value])
                ->get()->contains(fn (CorrectionRequest $existing) =>
                    ($existing->original_values['revision'] ?? null) === $revision)) {
                $this->guard->reject('correction', 'An unresolved financial correction already targets this record.');
            }

            // Use the common request numbering, immutable request and audit workflow.
            return app(CorrectionService::class)->submit($actor, $entity, (string) $id, $type,
                $this->guard->reason($reason), $changes, $original, $ipAddress);
        }, 3);
    }

    public function execute(User $actor, int $requestId, ?string $ipAddress = null): CorrectionRequest
    {
        return DB::transaction(function () use ($actor, $requestId, $ipAddress) {
            $actor = $this->guard->actor($actor, 'admin');
            $candidate = CorrectionRequest::query()->findOrFail($requestId);
            if (! self::supports($candidate) || ! ctype_digit((string) $candidate->entity_key)
                || (int) $candidate->entity_key < 1) {
                $this->guard->reject('correction', 'Unsupported financial correction.');
            }
            $id = (int) $candidate->entity_key;
            $connection = $this->connectionId($candidate->entity_type, $id);
            $revision = $this->guard->lockConnection($connection);
            $request = CorrectionRequest::query()->lockForUpdate()->findOrFail($requestId);
            $time = CarbonImmutable::now('UTC');
            if (! $request->isApproved() || $request->reviewed_by === null || $request->reviewed_at === null
                || $request->reviewed_at->greaterThan($time)
                || (int) $request->requested_by === (int) $request->reviewed_by
                || (int) $request->requested_by === (int) $actor->id) {
                $this->guard->reject('status', 'Only independently approved, unexecuted corrections may be executed.');
            }
            $changes = $request->requested_changes ?? [];
            $original = $this->snapshot($request->entity_type, $id, $request->correction_type, $changes, $revision);
            // JSONB may reorder object keys. Compare the server-built values by key.
            $stored = $request->original_values ?? [];
            ksort($stored);
            ksort($original);
            if ($stored !== $original) {
                $this->guard->reject('correction', 'Financial records changed since submission. Submit a new reviewed correction.');
            }
            $reason = $this->guard->reason($request->reason);
            match ($request->correction_type) {
                self::ADJUSTMENT => $this->adjust($actor, $request, $id, $original, $changes, $reason, $time, $ipAddress),
                self::REVERSAL => $this->reverse($actor, $request, $id, $reason, $time, $ipAddress),
                self::CANCELLATION => $this->cancelBill($actor, $request, $id, $reason, $time, $ipAddress),
            };
            $request->forceFill([
                'status' => CorrectionStatus::EXECUTED,
                'executed_by' => $actor->id,
                'executed_at' => $time,
            ])->save();
            $this->audit->record($actor, 'CORRECTION_EXECUTED', 'correction_requests', $request->id,
                'Financial correction '.$request->number.' executed.',
                ['status' => CorrectionStatus::APPROVED->value],
                ['number' => $request->number, 'status' => CorrectionStatus::EXECUTED->value, 'executed_by' => $actor->id],
                $reason, $ipAddress);

            return $request->refresh();
        }, 3);
    }

    private function connectionId(string $entity, int $id): int
    {
        return (int) ($entity === 'bills' ? Bill::query()->findOrFail($id) : Payment::query()->findOrFail($id))->service_connection_id;
    }

    private function snapshot(string $entity, int $id, string $type, array $changes, string $revision): array
    {
        if ($entity === 'bills') {
            $bill = Bill::query()->findOrFail($id);
            $balance = $this->balances->calculate($bill);
            if ($bill->issue_status !== Bill::STATUS_ISSUED || ! $balance['effective']) {
                $this->guard->reject('bill', 'Only effective issued bills can be corrected.');
            }
            if ($type === self::ADJUSTMENT) {
                if (array_keys($changes) !== ['corrected_payable']) {
                    $this->guard->reject('correction', 'Expected one corrected payable amount.');
                }
                $corrected = $this->guard->money($changes['corrected_payable'], true);
                if ($corrected === $balance['adjusted_payable']) {
                    $this->guard->reject('amount', 'Corrected payable must differ from the existing amount.');
                }
                if (BigDecimal::of($balance['effective_settlement'])->minus($corrected)
                    ->compareTo($balance['reserved_refunds']) < 0 && $balance['reserved_refunds'] !== '0.00') {
                    $this->guard->reject('amount', 'Adjustment would invalidate an existing refund reservation.');
                }
            } elseif ($type === self::CANCELLATION) {
                if ($changes !== ['cancel_bill' => true] || $balance['effective_settlement'] !== '0.00'
                    || $balance['reserved_refunds'] !== '0.00') {
                    $this->guard->reject('bill', 'Cancellation requires no effective settlement or pending refunds.');
                }
            } else {
                $this->guard->reject('correction', 'Unsupported bill correction.');
            }

            return ['number' => $bill->number, 'revision' => $revision,
                'original_amount' => $balance['original_amount'], 'adjusted_payable' => $balance['adjusted_payable'],
                'effective_settlement' => $balance['effective_settlement'], 'reserved_refunds' => $balance['reserved_refunds']];
        }

        $payment = Payment::query()->with('allocations.bill', 'validReceipt', 'reversal')->findOrFail($id);
        if ($type !== self::REVERSAL || $changes !== ['reverse_full_payment' => true]
            || $payment->status !== Payment::STATUS_RECORDED || $payment->reversal !== null
            || $payment->validReceipt === null || $payment->allocations->isEmpty()) {
            $this->guard->reject('payment', 'Only a valid recorded payment can be fully reversed.');
        }
        if ($payment->refunds()->whereIn('status', [Refund::STATUS_PENDING_APPROVAL, Refund::STATUS_APPROVED, Refund::STATUS_COMPLETED])->exists()) {
            $this->guard->reject('payment', 'A reversal conflicts with pending, approved or completed refunds.');
        }
        foreach ($payment->allocations as $allocation) {
            $balance = $this->balances->calculate($allocation->bill_id);
            if (! $balance['effective'] || $payment->received_at->greaterThan(CarbonImmutable::now('UTC'))
                || ($balance['reserved_refunds'] !== '0.00'
                    && BigDecimal::of($balance['excess_settlement'])->minus($allocation->amount)->compareTo($balance['reserved_refunds']) < 0)) {
                $this->guard->reject('payment', 'Reversal would invalidate an effective bill or another refund reservation.');
            }
        }

        return ['number' => $payment->number, 'amount' => $payment->amount,
            'receipt_number' => $payment->validReceipt->number, 'revision' => $revision];
    }

    private function adjust(User $actor, CorrectionRequest $request, int $id, array $original, array $changes, string $reason, CarbonImmutable $time, ?string $ipAddress): BillingAdjustment
    {
        $target = $this->guard->money($changes['corrected_payable'], true);
        $difference = BigDecimal::of($target)->minus($original['adjusted_payable']);
        $type = $difference->isPositive() ? BillingAdjustment::TYPE_DEBIT : BillingAdjustment::TYPE_CREDIT;
        $amount = $this->guard->money((string) ($difference->isNegative() ? $difference->negated() : $difference));
        $adjustment = BillingAdjustment::create([
            'number' => $this->numbers->nextAdjustment($time), 'bill_id' => $id,
            'correction_request_id' => $request->id, 'type' => $type, 'amount' => $amount,
            'reason' => $reason, 'computation_snapshot' => [
                ...$original, 'corrected_payable' => $target, 'type' => $type, 'amount' => $amount,
            ],
            'authorized_by' => $request->reviewed_by, 'executed_by' => $actor->id, 'executed_at' => $time,
        ]);
        $this->balances->calculate($id);
        $this->audit->record($actor, 'BILLING_ADJUSTMENT_EXECUTED', 'billing_adjustments', $adjustment->id,
            'Billing adjustment '.$adjustment->number.' posted.', $original,
            ['number' => $adjustment->number, 'bill_id' => $id, 'type' => $type, 'amount' => $amount, 'corrected_payable' => $target],
            $reason, $ipAddress);

        return $adjustment;
    }

    private function reverse(User $actor, CorrectionRequest $request, int $id, string $reason, CarbonImmutable $time, ?string $ipAddress): Payment
    {
        $payment = Payment::query()->with('allocations', 'validReceipt')->findOrFail($id);
        $reversal = $payment->reversal()->create([
            'number' => $this->numbers->nextReversal($time), 'correction_request_id' => $request->id,
            'amount' => $payment->amount, 'reason' => $reason, 'authorized_by' => $request->reviewed_by,
            'executed_by' => $actor->id, 'executed_at' => $time,
        ]);
        $payment->validReceipt->update([
            'status' => Receipt::STATUS_VOIDED, 'void_reason' => $reason,
            'voided_by' => $actor->id, 'voided_at' => $time,
        ]);
        $payment->update(['status' => Payment::STATUS_REVERSED]);
        // Reconciliation is delivered in the next member handoff. Before
        // that schema exists, there cannot be remittance links to invalidate.
        // If any reconciliation schema or service is present, require the
        // full reconciliation callback; a missing dependency rolls back.
        if (class_exists(ReconciliationService::class)
            || Schema::hasTable('remittances')
            || Schema::hasTable('remittance_payments')
            || Schema::hasTable('reconciliation_discrepancies')) {
            app(ReconciliationService::class)->recordPaymentReversal($actor, $payment, $ipAddress);
        }
        foreach ($payment->allocations as $allocation) {
            $this->balances->calculate($allocation->bill_id);
        }
        $this->audit->record($actor, 'PAYMENT_REVERSED', 'payment_reversals', $reversal->id,
            'Payment '.$payment->number.' fully reversed; original receipt voided.',
            ['payment_status' => Payment::STATUS_RECORDED],
            ['number' => $reversal->number, 'payment_number' => $payment->number, 'amount' => $payment->amount,
                'payment_status' => Payment::STATUS_REVERSED, 'receipt_number' => $payment->validReceipt->number],
            $reason, $ipAddress);

        return $payment;
    }

    private function cancelBill(User $actor, CorrectionRequest $request, int $id, string $reason, CarbonImmutable $time, ?string $ipAddress): Bill
    {
        $bill = Bill::query()->findOrFail($id);
        $bill->update(['issue_status' => Bill::STATUS_CANCELLED, 'cancelled_by' => $actor->id,
            'cancelled_at' => $time, 'cancellation_reason' => $reason]);
        $this->balances->calculate($bill);
        // Release reading eligibility only if no other effective bill uses it.
        // Historical links and original observed values remain untouched.
        $released = [];
        $readingIds = $bill->readingLinks()->orderBy('meter_reading_id')->pluck('meter_reading_id');
        foreach (MeterReading::query()->whereIn('id', $readingIds)->orderBy('id')->lockForUpdate()->get() as $reading) {
            if ($reading->status === ReadingStatus::BILLED
                && ! BillMeterReading::query()->where('meter_reading_id', $reading->id)
                    ->whereHas('bill', fn ($query) => $query->where('issue_status', Bill::STATUS_ISSUED))->exists()) {
                $status = $reading->is_abnormal ? ReadingStatus::FLAGGED : ReadingStatus::SUBMITTED;
                $reading->update(['status' => $status]);
                $released[] = ['reading_id' => $reading->id, 'status' => $status->value];
            }
        }
        $this->audit->record($actor, 'BILL_CANCELLED', 'bills', $id,
            'Issued bill '.$bill->number.' cancelled without deleting its history.',
            ['issue_status' => Bill::STATUS_ISSUED],
            ['number' => $bill->number, 'issue_status' => Bill::STATUS_CANCELLED, 'correction_request_id' => $request->id,
                'released_readings' => $released],
            $reason, $ipAddress);

        return $bill;
    }
}
