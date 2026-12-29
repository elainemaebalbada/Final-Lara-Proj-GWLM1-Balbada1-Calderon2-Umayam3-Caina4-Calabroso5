<?php

namespace App\Services\Billing;

use App\Models\ActivityLog;
use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\PaymentReversal;
use App\Models\Refund;
use App\Models\Receipt;
use App\Models\Remittance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Monthly immutable financial document numbers. */
final class FinancialNumberService
{
    public function nextPayment(CarbonImmutable $time): string
    {
        return $this->next(Payment::class, 'AQ-PAY', 561102, $time);
    }

    public function nextReceipt(CarbonImmutable $time): string
    {
        return $this->next(Receipt::class, 'AQ-RCT', 561103, $time);
    }

    public function nextAdjustment(CarbonImmutable $time): string
    {
        return $this->next(BillingAdjustment::class, 'AQ-ADJ', 561104, $time);
    }

    public function nextReversal(CarbonImmutable $time): string
    {
        return $this->next(PaymentReversal::class, 'AQ-REV', 561105, $time);
    }

    public function nextRefund(CarbonImmutable $time): string
    {
        return $this->next(Refund::class, 'AQ-REF', 561106, $time);
    }

    public function nextRemittance(CarbonImmutable $time): string
    {
        return $this->next(Remittance::class, 'AQ-RMT', 561108, $time);
    }

    private function next(string $model, string $document, int $namespace, CarbonImmutable $time): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Financial numbers require an open transaction.');
        }

        $month = $time->setTimezone('Asia/Manila')->format('Ym');
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(CAST(? AS INTEGER), CAST(? AS INTEGER))', [$namespace, (int) $month]);
        }

        $prefix = $document.'-'.$month.'-';
        $last = $model::query()->where('number', 'like', $prefix.'%')->max('number');
        if ($model === Remittance::class) {
            // Eligible draft deletion must never recycle an audited number.
            foreach (ActivityLog::query()->where('action', 'REMITTANCE_DRAFT_DELETED')->cursor() as $entry) {
                $deleted = $entry->old_values['number'] ?? null;
                if (is_string($deleted) && str_starts_with($deleted, $prefix)
                    && preg_match('/^[0-9]{5}$/D', substr($deleted, strlen($prefix)))
                    && ($last === null || strcmp($deleted, $last) > 0)) {
                    $last = $deleted;
                }
            }
        }
        $next = $last === null ? 1 : ((int) substr($last, -5)) + 1;
        if ($next > 99999) {
            throw ValidationException::withMessages(['number' => 'The monthly document sequence has been exhausted.']);
        }

        return $prefix.sprintf('%05d', $next);
    }
}
