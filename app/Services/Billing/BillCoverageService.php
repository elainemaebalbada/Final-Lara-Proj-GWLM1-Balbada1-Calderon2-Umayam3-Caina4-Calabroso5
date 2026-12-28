<?php

namespace App\Services\Billing;

use App\Models\Bill;
use App\Models\BillMeterReading;
use App\Models\BillPeriod;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Billing issue-time coverage guard. Preview may be stale; call this guard
 * inside the issuance transaction before persisting a bill and its links.
 */
final class BillCoverageService
{
    /**
     * @param list<int> $readingIds Actual charge-bearing reading identifiers.
     */
    public function assertAvailable(
        int $connectionId,
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $readingIds,
    ): void {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Bill coverage must be checked inside the issuance transaction.');
        }

        if ($end->lessThanOrEqualTo($start)) {
            $this->reject('coverage', 'The coverage end must be after its start.');
        }

        if ($readingIds === []) {
            $this->reject('readings', 'Select distinct charge-bearing meter readings.');
        }

        foreach ($readingIds as $id) {
            if (! is_int($id) || $id <= 0) {
                $this->reject('readings', 'Meter reading identifiers must be positive integers.');
            }
        }

        if (count($readingIds) !== count(array_unique($readingIds))) {
            $this->reject('readings', 'Select distinct charge-bearing meter readings.');
        }

        // All issue/cancellation and payment workflows must serialize using
        // this same connection-first lock order, including on an empty bill set.
        ServiceConnection::query()->lockForUpdate()->findOrFail($connectionId);

        $issuedBillIds = Bill::query()
            ->where('service_connection_id', $connectionId)
            ->where('issue_status', Bill::STATUS_ISSUED)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if (BillPeriod::query()
            ->whereIn('bill_id', $issuedBillIds)
            ->where('coverage_start', '<', $end->utc())
            ->where('coverage_end', '>', $start->utc())
            ->exists()) {
            $this->reject('coverage', 'The selected interval overlaps existing effective bill coverage.');
        }

        $readings = MeterReading::query()
            ->whereIn('id', $readingIds)
            ->whereHas('concessionaire', fn ($query) => $query->where('service_connection_id', $connectionId))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($readings->count() !== count($readingIds)) {
            $this->reject('readings', 'A selected reading does not belong to this service connection.');
        }

        if (BillMeterReading::query()
            ->whereIn('meter_reading_id', $readingIds)
            ->whereHas('bill', fn ($query) => $query->where('issue_status', Bill::STATUS_ISSUED))
            ->exists()) {
            $this->reject('readings', 'A selected reading is already linked to an effective issued bill.');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
