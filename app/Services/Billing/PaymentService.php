<?php

namespace App\Services\Billing;

use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\RefundAllocation;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\AuditService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Record actual received payment, not a payment gateway or advance wallet.
 * One connection / responsible ownership version per payment.
 */
final class PaymentService
{
    public function __construct(
        private readonly BillBalanceService $balances,
        private readonly PaymentAllocationService $allocator,
        private readonly FinancialNumberService $numbers,
        private readonly ReceiptService $receipts,
        private readonly AuditService $audit,
    ) {}

    public function preview(
        User $actor,
        int $connectionId,
        int $ownershipVersion,
        array $data,
        ?string $overrideReason = null,
    ): array {
        return DB::transaction(function () use ($actor, $connectionId, $ownershipVersion, $data, $overrideReason) {
            $actor = $this->authorizedActor($actor);
            $plan = $this->prepare($actor, $connectionId, $ownershipVersion, $data, $overrideReason);

            return [...$plan, 'fingerprint' => $this->fingerprint($plan)];
        }, 3);
    }

    public function record(
        User $actor,
        int $connectionId,
        int $ownershipVersion,
        array $data,
        string $expectedFingerprint,
        ?string $overrideReason = null,
        ?string $ipAddress = null,
    ): Payment {
        try {
            return DB::transaction(function () use ($actor, $connectionId, $ownershipVersion, $data, $expectedFingerprint, $overrideReason, $ipAddress) {
                $actor = $this->authorizedActor($actor);
                $plan = $this->prepare($actor, $connectionId, $ownershipVersion, $data, $overrideReason);
                if (! hash_equals($this->fingerprint($plan), $expectedFingerprint)) {
                    $this->reject('preview', 'Payment details or balances changed. Preview again before recording.');
                }

                $time = CarbonImmutable::now('Asia/Manila');
                if ($time->toDateString() !== $plan['received_on']) {
                    $this->reject('preview', 'The payment date changed. Preview again.');
                }
                $number = $this->numbers->nextPayment($time);
                // Serialize the number, then recheck noncash uniqueness. The
                // database unique key is the final guard across month boundaries.
                $this->assertReferenceAvailable($plan['payment']);

                $payment = Payment::create([
                    ...$plan['payment'],
                    'number' => $number,
                    'status' => Payment::STATUS_RECORDED,
                    'received_by' => $actor->id,
                    'received_at' => $time->utc(),
                ]);

                foreach ($plan['allocations'] as $index => $allocation) {
                    $payment->allocations()->create([
                        'bill_id' => $allocation['bill_id'],
                        'amount' => $allocation['allocated_amount'],
                        'allocation_order' => $index + 1,
                    ]);
                }

                $receipt = $this->receipts->issue($payment, $actor, $time);
                $this->audit->record(
                    actor: $actor,
                    action: 'PAYMENT_RECORDED',
                    entityType: 'payments',
                    entityKey: $payment->id,
                    description: 'Payment '.$number.' recorded and receipt '.$receipt->number.' issued.',
                    newValues: [
                        'number' => $number,
                        'receipt_number' => $receipt->number,
                        'service_connection_id' => $connectionId,
                        'ownership_version' => $ownershipVersion,
                        'amount' => $payment->amount,
                        'method' => $payment->method,
                        'allocations' => $plan['allocations'],
                        'administrator_override' => $actor->isAdmin(),
                    ],
                    reason: $plan['override_reason'],
                    ipAddress: $ipAddress,
                );

                return $payment->fresh(['allocations.bill', 'validReceipt']);
            }, 3);
        } catch (QueryException $exception) {
            $message = $exception->getMessage();
            if (str_contains($message, 'payments_noncash_reference_unique')
                || str_contains($message, 'payments.method, payments.payment_provider, payments.external_reference')) {
                $this->reject('external_reference', 'This noncash payment reference has already been recorded.');
            }

            throw $exception;
        }
    }

    private function prepare(
        User $actor,
        int $connectionId,
        int $ownershipVersion,
        array $data,
        ?string $overrideReason,
    ): array {
        if (array_diff(array_keys($data), ['amount', 'method', 'payment_provider', 'external_reference', 'cash_tender', 'remarks', 'bill_ids']) !== []) {
            $this->reject('payment', 'Unsupported payment input.');
        }

        $reason = trim($overrideReason ?? '');
        if ($actor->isAdmin() && (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000)) {
            $this->reject('override_reason', 'Administrator recording requires a documented reason (5–1000 characters).');
        }
        if (! $actor->isAdmin() && array_key_exists('bill_ids', $data)) {
            $this->reject('bill_ids', 'Only an administrator may override FIFO allocation.');
        }

        $amount = $this->money($data['amount'] ?? null, 'amount');
        $method = $data['method'] ?? null;
        if (! in_array($method, [Payment::METHOD_CASH, Payment::METHOD_EWALLET, Payment::METHOD_BANK_TRANSFER], true)) {
            $this->reject('method', 'Choose cash, e-wallet or bank transfer.');
        }

        $provider = $this->optionalText($data['payment_provider'] ?? null, 'payment_provider', 100);
        $reference = $this->optionalText($data['external_reference'] ?? null, 'external_reference', 150);
        $remarks = $this->optionalText($data['remarks'] ?? null, 'remarks', 5000);
        $tender = $change = null;
        if ($method === Payment::METHOD_CASH) {
            if ($provider !== null || $reference !== null) {
                $this->reject('method', 'Cash payments cannot contain noncash provider or reference details.');
            }
            $tender = $this->money($data['cash_tender'] ?? null, 'cash_tender');
            $change = BigDecimal::of($tender)->minus($amount);
            if ($change->isNegative()) {
                $this->reject('cash_tender', 'Cash tender must cover the recorded payment amount.');
            }
            $change = (string) $change;
        } else {
            if ($provider === null || $reference === null
                || (array_key_exists('cash_tender', $data) && $data['cash_tender'] !== null && $data['cash_tender'] !== '')) {
                $this->reject('method', 'Noncash payments require provider and reference, without cash tender.');
            }
            $provider = mb_strtoupper($provider);
            if (mb_strlen($provider) > 100) {
                $this->reject('payment_provider', 'Payment provider is too long.');
            }
        }

        // Connection first, then bills by identifier, payments, allocations and
        // refunds. All dependent write services must use this same order.
        $connection = ServiceConnection::query()->lockForUpdate()->findOrFail($connectionId);
        if ($ownershipVersion < 1 || $ownershipVersion > (int) $connection->current_ownership_version) {
            $this->reject('ownership_version', 'Select a valid responsible ownership version.');
        }
        $billIds = Bill::query()->where('service_connection_id', $connectionId)
            ->where('ownership_version', $ownershipVersion)->orderBy('id')->lockForUpdate()->pluck('id');
        $paymentStates = Payment::query()->where('service_connection_id', $connectionId)
            ->orderBy('id')->lockForUpdate()->get(['id', 'status']);
        $paymentIds = $paymentStates->pluck('id');
        $allocationIds = PaymentAllocation::query()->whereIn('payment_id', $paymentIds)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $refundStates = Refund::query()->whereIn('payment_id', $paymentIds)
            ->orderBy('id')->lockForUpdate()->get(['id', 'status']);
        $refundAllocationIds = RefundAllocation::query()->whereIn('payment_allocation_id', $allocationIds)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $adjustmentIds = BillingAdjustment::query()->whereIn('bill_id', $billIds)->orderBy('id')->pluck('id');
        $ledgerRevision = hash('sha256', json_encode([
            $billIds->all(), $paymentStates->toArray(), $allocationIds->all(),
            $refundStates->toArray(), $refundAllocationIds->all(), $adjustmentIds->all(),
        ], JSON_THROW_ON_ERROR));

        $outstanding = $this->balances->getOutstandingBills($connectionId, $ownershipVersion);
        if ($outstanding === []) {
            $this->reject('amount', 'There are no outstanding issued bills for this responsible ownership.');
        }

        $available = array_column($outstanding, null, 'bill_id');
        $selected = $outstanding;
        if (array_key_exists('bill_ids', $data)) {
            $ids = $data['bill_ids'];
            if (! is_array($ids) || ! array_is_list($ids) || $ids === []) {
                $this->reject('bill_ids', 'Select distinct outstanding bill identifiers.');
            }
            $seen = [];
            $selected = [];
            foreach ($ids as $id) {
                if (! is_int($id) || $id <= 0 || isset($seen[$id]) || ! isset($available[$id])) {
                    $this->reject('bill_ids', 'Selected bills must be distinct and belong to this responsible ownership.');
                }
                $seen[$id] = true;
                $selected[] = $available[$id];
            }
        }

        $calculated = $this->allocator->allocate($amount, $selected);
        if (! BigDecimal::of($calculated['unapplied_amount'])->isZero()) {
            $this->reject('amount', 'Payment exceeds the outstanding balance of the selected bills. Advance payments are not allowed.');
        }

        $byNumber = array_column($selected, null, 'bill_number');
        $allocations = [];
        foreach ($calculated['allocations'] as $allocation) {
            $balance = $byNumber[$allocation['bill_number']];
            $allocations[] = [
                ...$allocation,
                'bill_id' => $balance['bill_id'],
                'billing_period' => $balance['billing_period'],
                'previous_balance' => $balance['outstanding_balance'],
            ];
        }

        // The responsible owner and anchor meter come from the first charged
        // bill's immutable snapshot, not from request data or today's owner.
        // Other meter segments on this same connection/version remain eligible.
        $anchor = $byNumber[$allocations[0]['bill_number']];
        $payer = $anchor['owner_snapshot'];
        if (! is_array($payer) || ! is_string($payer['full_name'] ?? null) || trim($payer['full_name']) === '') {
            $this->reject('ownership_version', 'The responsible bill has missing owner evidence.');
        }
        $payer['ownership_version'] = $ownershipVersion;

        $payment = [
            'service_connection_id' => $connectionId,
            'meter_number' => $anchor['meter_number'],
            'ownership_version' => $ownershipVersion,
            'payer_snapshot' => $payer,
            'amount' => $amount,
            'method' => $method,
            'payment_provider' => $provider,
            'external_reference' => $reference,
            'cash_tender' => $tender,
            'cash_change' => $change,
            'remarks' => $remarks,
        ];
        $this->assertReferenceAvailable($payment);

        return [
            'actor_id' => $actor->id,
            'received_on' => CarbonImmutable::now('Asia/Manila')->toDateString(),
            'payment' => $payment,
            'allocations' => $allocations,
            // Bind the preview to all current outstanding bills for that owner.
            'outstanding_bills' => $outstanding,
            'ledger_revision' => $ledgerRevision,
            'override_reason' => $actor->isAdmin() ? $reason : null,
        ];
    }

    private function assertReferenceAvailable(array $payment): void
    {
        if ($payment['method'] !== Payment::METHOD_CASH
            && Payment::query()->where('method', $payment['method'])
                ->where('payment_provider', $payment['payment_provider'])
                ->where('external_reference', $payment['external_reference'])->exists()) {
            $this->reject('external_reference', 'This noncash payment reference has already been recorded.');
        }
    }

    private function money(mixed $value, string $field): string
    {
        if ((! is_string($value) && ! is_int($value))
            || ! preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', (string) $value)) {
            $this->reject($field, 'Enter a monetary amount with up to two decimal places.');
        }
        $amount = BigDecimal::of((string) $value)->toScale(2);
        if (! $amount->isPositive()) {
            $this->reject($field, 'Amount must be greater than zero.');
        }

        return (string) $amount;
    }

    private function optionalText(mixed $value, string $field, int $maximum): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || mb_strlen($value) > $maximum) {
            $this->reject($field, 'Invalid text input.');
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function authorizedActor(User $actor): User
    {
        abort_unless($actor->exists, 403);
        $actor = User::query()->findOrFail($actor->id);
        abort_unless($actor->isActive() && ! $actor->requiresPasswordChange()
            && ($actor->isAdmin() || $actor->isCollector()), 403);

        return $actor;
    }

    private function fingerprint(array $plan): string
    {
        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
