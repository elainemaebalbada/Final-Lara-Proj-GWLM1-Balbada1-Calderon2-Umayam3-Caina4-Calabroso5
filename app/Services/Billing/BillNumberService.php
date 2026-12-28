<?php

namespace App\Services\Billing;

use App\Models\Bill;
use App\Support\BillNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use InvalidArgumentException;

final class BillNumberService
{
    public function generate(
        int $year,
        int $month,
        int $sequence
    ): string {
        return BillNumber::generate(
            $year,
            $month,
            $sequence
        );
    }

    /**
     * Allocate within the issue month, while the issuance transaction is open.
     * Acquire the monthly PostgreSQL transaction lock after connection/record
     * locks. Cancelled numbers remain in the sequence; never delete issued bills.
     * The caller must persist the numbered bill before committing.
     */
    public function nextForIssue(CarbonImmutable $issuedAt): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Bill number allocation requires an open transaction.');
        }

        $date = $issuedAt->setTimezone('Asia/Manila');
        $periodKey = (int) $date->format('Ym');
        if (DB::getDriverName() === 'pgsql') {
            // Separate namespace from other financial document sequences.
            DB::select('SELECT pg_advisory_xact_lock(CAST(? AS INTEGER), CAST(? AS INTEGER))', [561101, $periodKey]);
        }

        $prefix = 'AQ-BIL-'.$date->format('Ym').'-';
        $last = Bill::query()->where('number', 'like', $prefix.'%')->max('number');
        $sequence = $last === null ? 1 : ((int) substr($last, -5)) + 1;

        return $this->generate($date->year, $date->month, $sequence);
    }

    public function isValid(string $billNumber): bool
    {
        return BillNumber::isValid($billNumber);
    }

    public function validate(string $billNumber): string
    {
        if (!$this->isValid($billNumber)) {
            throw new InvalidArgumentException(
                'Bill number must follow AQ-BIL-YYYYMM-NNNNN format.'
            );
        }

        return $billNumber;
    }
}
