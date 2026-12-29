<?php

namespace App\Services;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Concessionaire;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Support\WaterOperationsAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class LifecycleReadingService
{
    /**
     * The caller must own the lifecycle transaction. A final observation is
     * actual evidence, not an estimate or an authorization to issue a bill.
     */
    public function recordFinal(
        Concessionaire $meter,
        User $actor,
        ReadingType $type,
        string $date,
        string $measurement,
        string $reason,
        string $field = 'final_reading',
    ): MeterReading {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Final observations require a lifecycle transaction.');
        }

        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);
        if (! in_array($type, [
            ReadingType::REPLACEMENT_FINAL, ReadingType::DISCONNECTION_FINAL,
            ReadingType::CLOSURE_FINAL, ReadingType::OWNERSHIP_TRANSFER,
        ], true)) {
            throw new LogicException('Unsupported lifecycle observation.');
        }

        $connection = ServiceConnection::query()->lockForUpdate()->findOrFail($meter->service_connection_id);
        $meter = Concessionaire::query()->lockForUpdate()->findOrFail($meter->meter_number);
        if ($meter->status !== MeterStatus::ACTIVE || $connection->status !== ConnectionStatus::ACTIVE) {
            $this->reject('meter_number', 'Actual final observations require an active meter and connection.');
        }

        if ($date > now('Asia/Manila')->toDateString()
            || $date <= $meter->installation_date->format('Y-m-d')) {
            $this->reject('replacement_date', 'The final observation must follow meter installation and cannot be in the future.');
        }

        $observations = MeterReading::query()
            ->where('meter_number', $meter->meter_number)
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->orderByDesc('reading_date')->orderByDesc('id')->lockForUpdate()->get();

        if ($observations->contains(fn (MeterReading $reading) =>
            $reading->is_abnormal || ! in_array($reading->status, [ReadingStatus::SUBMITTED, ReadingStatus::BILLED], true))) {
            $this->reject($field, 'Resolve draft or abnormal meter observations before completing this operation.');
        }

        $previous = $observations->first();
        if ($previous && $date <= $previous->reading_date->format('Y-m-d')) {
            $this->reject('replacement_date', 'The final observation must follow all existing effective reading dates.');
        }
        if ($previous && ! in_array($previous->reading_type, [
            ReadingType::INITIAL, ReadingType::REGULAR, ReadingType::RECONNECTION, ReadingType::OWNERSHIP_TRANSFER,
        ], true)) {
            $this->reject($field, 'The preceding lifecycle observation requires review.');
        }

        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $measurement)) {
            $this->reject($field, 'An actual nonnegative reading with up to three decimal places is required.');
        }

        $baseline = BigDecimal::of($previous?->current_reading ?? $meter->initial_reading)->toScale(3);
        $current = BigDecimal::of($measurement)->toScale(3);
        if ($current->compareTo($baseline) < 0) {
            $this->reject($field, 'The final reading cannot be lower than the latest accepted meter reading.');
        }

        return MeterReading::create([
            'meter_number' => $meter->meter_number,
            'billing_period' => substr($date, 0, 7).'-01',
            'reading_type' => $type,
            'previous_reading_id' => $previous?->id,
            'previous_reading' => (string) $baseline,
            'current_reading' => (string) $current,
            'consumption' => (string) $current->minus($baseline),
            'reading_date' => $date,
            'status' => ReadingStatus::SUBMITTED,
            'is_abnormal' => false,
            'remarks' => $reason,
            'recorded_by' => $actor->id,
            'verified_by' => $actor->id,
            'verified_at' => now(),
        ]);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
