<?php

namespace App\Services\Billing;

use App\Models\BillingAdjustment;
use App\Models\Payment;
use App\Models\PaymentReversal;
use App\Models\Refund;
use App\Models\Receipt;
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
        $next = $last === null ? 1 : ((int) substr($last, -5)) + 1;
        if ($next > 99999) {
            throw ValidationException::withMessages(['number' => 'The monthly document sequence has been exhausted.']);
        }

        return $prefix.sprintf('%05d', $next);
    }
}
