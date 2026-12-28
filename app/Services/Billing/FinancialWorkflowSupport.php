<?php

namespace App\Services\Billing;

use App\Models\Bill;
use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\RefundAllocation;
use App\Models\ServiceConnection;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Shared connection-first locking and input guards for financial corrections. */
final class FinancialWorkflowSupport
{
    public function lockConnection(int $connectionId): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Financial workflow requires a transaction.');
        }

        ServiceConnection::query()->lockForUpdate()->findOrFail($connectionId);
        $bills = Bill::query()->where('service_connection_id', $connectionId)
            ->orderBy('id')->lockForUpdate()->get(['id', 'issue_status']);
        $payments = Payment::query()->where('service_connection_id', $connectionId)
            ->orderBy('id')->lockForUpdate()->get(['id', 'status']);
        $allocations = PaymentAllocation::query()->whereIn('payment_id', $payments->pluck('id'))
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $refunds = Refund::query()->whereIn('payment_id', $payments->pluck('id'))
            ->orderBy('id')->lockForUpdate()->get(['id', 'status']);
        $refundLinks = RefundAllocation::query()->whereIn('payment_allocation_id', $allocations)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $receipts = Receipt::query()->whereIn('payment_id', $payments->pluck('id'))
            ->orderBy('id')->lockForUpdate()->get(['id', 'status']);
        $adjustments = BillingAdjustment::query()->whereIn('bill_id', $bills->pluck('id'))
            ->orderBy('id')->lockForUpdate()->pluck('id');

        return hash('sha256', json_encode([
            $bills->toArray(), $payments->toArray(), $allocations->all(), $refunds->toArray(),
            $refundLinks->all(), $receipts->toArray(), $adjustments->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function actor(User $actor, string ...$roles): User
    {
        if (! $actor->exists) {
            throw new AuthorizationException('A persisted employee is required.');
        }
        $actor = User::query()->findOrFail($actor->id);
        $allowed = ($actor->isAdmin() && in_array('admin', $roles, true))
            || ($actor->isCollector() && in_array('collector', $roles, true))
            || ($actor->isTreasurer() && in_array('treasurer', $roles, true));
        if (! $allowed || ! $actor->isActive() || $actor->requiresPasswordChange()) {
            throw new AuthorizationException('This employee is not authorized for the financial action.');
        }

        return $actor;
    }

    public function money(mixed $value, bool $allowZero = false): string
    {
        if ((! is_string($value) && ! is_int($value))
            || ! preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,2})?$/D', (string) $value)) {
            $this->reject('amount', 'Enter a valid amount with up to two decimal places.');
        }
        $amount = BigDecimal::of((string) $value)->toScale(2);
        if (! $allowZero && ! $amount->isPositive()) {
            $this->reject('amount', 'Amount must be positive.');
        }

        return (string) $amount;
    }

    public function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 5000) {
            $this->reject('reason', 'A documented reason of up to 5000 characters is required.');
        }

        return $reason;
    }

    public function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
