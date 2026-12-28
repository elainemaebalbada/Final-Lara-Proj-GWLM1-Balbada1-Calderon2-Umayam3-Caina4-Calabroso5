<?php

namespace App\Services\Billing;

use App\Models\BillingAdjustment;
use App\Models\CorrectionRequest;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\RefundAllocation;
use App\Models\User;
use App\Services\AuditService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Actual correction-created refund entitlement, authorization and disbursement. */
final class RefundWorkflowService
{
    private const RESERVED_OR_COMPLETED = [
        Refund::STATUS_PENDING_APPROVAL, Refund::STATUS_APPROVED, Refund::STATUS_COMPLETED,
    ];

    public function __construct(
        private readonly FinancialWorkflowSupport $guard,
        private readonly FinancialNumberService $numbers,
        private readonly BillBalanceService $balances,
        private readonly AuditService $audit,
    ) {}

    public function calculateEntitlement(int $paymentId, int $adjustmentId): array
    {
        return DB::transaction(function () use ($paymentId, $adjustmentId) {
            $this->lockPaymentConnection($paymentId);

            return $this->entitlement($paymentId, $adjustmentId);
        }, 3);
    }

    public function request(User $actor, int $paymentId, int $adjustmentId, string $amount, string $reason, ?string $ipAddress = null): Refund
    {
        return DB::transaction(function () use ($actor, $paymentId, $adjustmentId, $amount, $reason, $ipAddress) {
            $actor = $this->guard->actor($actor, 'collector');
            $this->lockPaymentConnection($paymentId);
            $amount = $this->guard->money($amount);
            $reason = $this->guard->reason($reason);
            $plan = $this->entitlement($paymentId, $adjustmentId);
            if (Refund::query()->where('payment_id', $paymentId)->where('billing_adjustment_id', $adjustmentId)
                ->whereIn('status', [Refund::STATUS_PENDING_APPROVAL, Refund::STATUS_APPROVED])->exists()) {
                $this->guard->reject('refund', 'An unresolved refund already exists for this payment and credit correction.');
            }
            if (BigDecimal::of($amount)->compareTo($plan['available_amount']) > 0) {
                $this->guard->reject('amount', 'Requested refund exceeds current correction-created refundable entitlement.');
            }

            $time = CarbonImmutable::now('UTC');
            $refund = Refund::create([
                'number' => $this->numbers->nextRefund($time), 'payment_id' => $paymentId,
                'billing_adjustment_id' => $adjustmentId, 'correction_request_id' => $plan['correction_request_id'],
                'amount' => $amount, 'reason' => $reason, 'status' => Refund::STATUS_PENDING_APPROVAL,
            ]);
            $refund->allocations()->create(['payment_allocation_id' => $plan['payment_allocation_id'], 'amount' => $amount]);
            $this->balances->calculate($plan['bill_id']);
            $this->audit->record($actor, 'REFUND_REQUESTED', 'refunds', $refund->id,
                'Refund '.$refund->number.' requested and entitlement reserved.', null,
                ['number' => $refund->number, 'payment_id' => $paymentId, 'billing_adjustment_id' => $adjustmentId,
                    'amount' => $amount, 'status' => $refund->status], $reason, $ipAddress);

            return $refund->fresh(['allocations']);
        }, 3);
    }

    public function approve(User $actor, int $refundId, ?string $ipAddress = null): Refund
    {
        return $this->transition($actor, $refundId, Refund::STATUS_APPROVED, null, null, null, $ipAddress);
    }

    public function reject(User $actor, int $refundId, string $reason, ?string $ipAddress = null): Refund
    {
        return $this->transition($actor, $refundId, Refund::STATUS_REJECTED, null, null, $reason, $ipAddress);
    }

    public function cancel(User $actor, int $refundId, string $reason, ?string $ipAddress = null): Refund
    {
        return $this->transition($actor, $refundId, Refund::STATUS_CANCELLED, null, null, $reason, $ipAddress);
    }

    /** Register an already completed real-world disbursement, never initiate a transfer. */
    public function disburse(User $actor, int $refundId, string $method, ?string $externalReference = null, ?string $ipAddress = null): Refund
    {
        return $this->transition($actor, $refundId, Refund::STATUS_COMPLETED, $method, $externalReference, null, $ipAddress);
    }

    private function transition(User $actor, int $refundId, string $next, ?string $method, ?string $externalReference, ?string $reason, ?string $ipAddress): Refund
    {
        return DB::transaction(function () use ($actor, $refundId, $next, $method, $externalReference, $reason, $ipAddress) {
            $actor = $this->guard->actor($actor, $next === Refund::STATUS_COMPLETED ? 'treasurer' : 'admin');
            $candidate = Refund::query()->findOrFail($refundId);
            $this->lockPaymentConnection($candidate->payment_id);
            $refund = Refund::query()->lockForUpdate()->with('allocations')->findOrFail($refundId);
            $old = $refund->status;
            $allowed = match ($next) {
                Refund::STATUS_APPROVED, Refund::STATUS_REJECTED => $old === Refund::STATUS_PENDING_APPROVAL,
                Refund::STATUS_CANCELLED => in_array($old, [Refund::STATUS_PENDING_APPROVAL, Refund::STATUS_APPROVED], true),
                Refund::STATUS_COMPLETED => $old === Refund::STATUS_APPROVED,
                default => false,
            };
            if (! $allowed) {
                $this->guard->reject('status', 'Refund status does not permit this action.');
            }
            $attributes = ['status' => $next];
            $time = CarbonImmutable::now('UTC');
            if ($next === Refund::STATUS_APPROVED || $next === Refund::STATUS_COMPLETED) {
                // Add back this refund's existing reservation only while revalidating it.
                $plan = $this->entitlement($refund->payment_id, $refund->billing_adjustment_id, $refund);
                if (BigDecimal::of($refund->amount)->compareTo($plan['available_amount']) > 0) {
                    $this->guard->reject('amount', 'Refund entitlement changed; resolve the reservation before proceeding.');
                }
                if ($next === Refund::STATUS_APPROVED) {
                    // The original requester is captured in the audit entry.
                    $requester = \App\Models\ActivityLog::query()->where('entity_type', 'refunds')
                        ->where('entity_key', (string) $refund->id)->where('action', 'REFUND_REQUESTED')->first();
                    if ($requester === null || (int) $requester->user_id === (int) $actor->id) {
                        $this->guard->reject('status', 'Independent refund authorization is required.');
                    }
                    $attributes += ['authorized_by' => $actor->id, 'authorized_at' => $time];
                } else {
                    if ((int) $refund->authorized_by === (int) $actor->id || $refund->authorized_at === null
                        || $refund->authorized_at->greaterThan($time)) {
                        $this->guard->reject('status', 'An independently authorized refund is required before disbursement.');
                    }
                    if (! in_array($method, [Payment::METHOD_CASH, Payment::METHOD_EWALLET, Payment::METHOD_BANK_TRANSFER], true)) {
                        $this->guard->reject('method', 'Select the actual disbursement method.');
                    }
                    $reference = trim($externalReference ?? '');
                    if (mb_strlen($reference) > 150 || ($method === Payment::METHOD_CASH && $reference !== '')
                        || ($method !== Payment::METHOD_CASH && $reference === '')) {
                        $this->guard->reject('external_reference', 'Noncash disbursements require an external reference; cash must not have one.');
                    }
                    // A transaction-wide PostgreSQL advisory lock serializes noncash
                    // evidence checks even across different service connections.
                    if ($method !== Payment::METHOD_CASH) {
                        if (DB::getDriverName() === 'pgsql') {
                            DB::select('SELECT pg_advisory_xact_lock(561107, 1)');
                        }
                        if (Refund::query()->where('status', Refund::STATUS_COMPLETED)->where('method', $method)
                            ->where('external_reference', $reference)->exists()) {
                            $this->guard->reject('external_reference', 'This disbursement reference was already recorded.');
                        }
                    }
                    $attributes += ['method' => $method, 'external_reference' => $reference === '' ? null : $reference,
                        'processed_by' => $actor->id, 'processed_at' => $time];
                }
            } else {
                $reason = $this->guard->reason($reason ?? '');
            }
            $refund->update($attributes);
            $adjustment = BillingAdjustment::query()->findOrFail($refund->billing_adjustment_id);
            $this->balances->calculate($adjustment->bill_id);
            $this->audit->record($actor, 'REFUND_'.$next, 'refunds', $refund->id,
                'Refund '.$refund->number.' moved to '.$next.'.', ['status' => $old],
                ['number' => $refund->number, 'status' => $next, 'amount' => $refund->amount,
                    'method' => $refund->method, 'processed_by' => $refund->processed_by], $reason ?? $refund->reason, $ipAddress);

            return $refund->fresh(['allocations']);
        }, 3);
    }

    private function lockPaymentConnection(int $paymentId): void
    {
        $payment = Payment::query()->findOrFail($paymentId);
        $this->guard->lockConnection($payment->service_connection_id);
    }

    private function entitlement(int $paymentId, int $adjustmentId, ?Refund $ownReservation = null): array
    {
        $payment = Payment::query()->with('reversal', 'validReceipt')->findOrFail($paymentId);
        $adjustment = BillingAdjustment::query()->with('bill')->findOrFail($adjustmentId);
        $correction = CorrectionRequest::query()->findOrFail($adjustment->correction_request_id);
        if ($payment->status !== Payment::STATUS_RECORDED || $payment->reversal !== null
            || $payment->validReceipt === null || $payment->received_at->greaterThan(CarbonImmutable::now('UTC'))) {
            $this->guard->reject('payment', 'Refunds require a valid recorded payment.');
        }
        if ($adjustment->type !== BillingAdjustment::TYPE_CREDIT || ! $correction->isExecuted()
            || $correction->entity_type !== 'bills' || (string) $correction->entity_key !== (string) $adjustment->bill_id
            || $correction->correction_type !== FinancialCorrectionService::ADJUSTMENT
            || $adjustment->executed_at->greaterThan(CarbonImmutable::now('UTC'))
            || (int) $adjustment->bill->service_connection_id !== (int) $payment->service_connection_id
            || (int) $adjustment->bill->ownership_version !== (int) $payment->ownership_version) {
            $this->guard->reject('adjustment', 'Select an executed credit correction for the original responsible ownership.');
        }
        $allocation = PaymentAllocation::query()->where('payment_id', $paymentId)->where('bill_id', $adjustment->bill_id)->first();
        if ($allocation === null) {
            $this->guard->reject('payment', 'The payment was not allocated to the corrected bill.');
        }
        $balance = $this->balances->calculate($adjustment->bill_id);
        if (! $balance['effective']) {
            $this->guard->reject('bill', 'Refunds require an effective corrected bill.');
        }

        // Each refund belongs to one credit correction and its specific bill
        // allocation, even when the original payment covered multiple bills.
        $active = Refund::query()->where('billing_adjustment_id', $adjustmentId)
            ->whereIn('status', self::RESERVED_OR_COMPLETED)->pluck('amount');
        $creditUsed = BigDecimal::zero()->toScale(2);
        foreach ($active as $amount) {
            $creditUsed = $creditUsed->plus($amount);
        }
        $used = BigDecimal::zero()->toScale(2);
        $links = RefundAllocation::query()->with('refund')->where('payment_allocation_id', $allocation->id)->get();
        foreach ($links as $link) {
            if (in_array($link->refund->status, self::RESERVED_OR_COMPLETED, true)) {
                $used = $used->plus($link->amount);
            }
        }
        $addBack = BigDecimal::zero()->toScale(2);
        if ($ownReservation !== null) {
            if ((int) $ownReservation->correction_request_id !== (int) $correction->id
                || $ownReservation->allocations->count() !== 1
                || (int) $ownReservation->allocations->first()->payment_allocation_id !== (int) $allocation->id
                || $ownReservation->allocations->first()->amount !== $ownReservation->amount) {
                $this->guard->reject('refund', 'Refund reservation does not match the approved credit and allocation.');
            }
            $addBack = BigDecimal::of($ownReservation->amount);
        }
        $caps = [
            BigDecimal::of($balance['refundable_excess'])->plus($addBack),
            BigDecimal::of($allocation->amount)->minus($used)->plus($addBack),
            BigDecimal::of($adjustment->amount)->minus($creditUsed)->plus($addBack),
        ];
        $available = $caps[0];
        foreach ($caps as $cap) {
            if ($cap->compareTo($available) < 0) {
                $available = $cap;
            }
        }
        if ($available->isNegative()) {
            $this->guard->reject('refund', 'Conflicting refund allocations require review.');
        }

        return ['payment_id' => $paymentId, 'bill_id' => $adjustment->bill_id,
            'billing_adjustment_id' => $adjustmentId, 'correction_request_id' => $correction->id,
            'payment_allocation_id' => $allocation->id, 'available_amount' => (string) $available];
    }
}
