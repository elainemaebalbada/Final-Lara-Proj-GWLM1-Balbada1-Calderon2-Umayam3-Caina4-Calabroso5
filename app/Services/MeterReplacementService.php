<?php

namespace App\Services;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingType;
use App\Models\ClassificationHistory;
use App\Models\Concessionaire;
use App\Models\ServiceConnection;
use App\Models\MeterReplacement;
use App\Models\User;
use App\Support\WaterOperationsAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MeterReplacementService
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly ClassificationHistoryService $classifications,
        private readonly LifecycleReadingService $lifecycleReadings,
        private readonly MeterReadingService $readings,
    ) {}

    /**
     * Record a meter replacement.
     */
    public function replace(
        array $data,
        User $actor,
        ?string $ipAddress = null
    ): MeterReplacement {
        if ($actor->exists) {
            abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);
        }

        if (! $actor->exists) {
            throw new InvalidArgumentException(
                'A persisted employee is required.'
            );
        }

        $oldMeterNumber = trim(
            (string) ($data['old_meter_number'] ?? '')
        );

        $newMeterNumber = trim(
            (string) ($data['new_meter_number'] ?? '')
        );

        if (
            $oldMeterNumber === ''
            || $newMeterNumber === ''
        ) {
            throw ValidationException::withMessages([
                'old_meter_number' => 'Both meter numbers are required.',
            ]);
        }

        if (! preg_match('/^[0-9]{1,50}$/D', $newMeterNumber)) {
            throw ValidationException::withMessages(['new_meter_number' => 'Enter an unused numeric meter number.']);
        }

        if ($oldMeterNumber === $newMeterNumber) {
            throw ValidationException::withMessages([
                'new_meter_number' => 'The new meter must be different from the old meter.',
            ]);
        }

        $replacementDate = $this->parseDate(
            $data['replacement_date'] ?? null
        );

        if ($replacementDate->toDateString() > now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages([
                'replacement_date' => 'Future replacement dates are not allowed.',
            ]);
        }

        $oldFinalReading = $this->toMilli(
            $data['old_final_reading'] ?? null,
            'old_final_reading'
        );

        $newInitialReading = $this->toMilli(
            $data['new_initial_reading'] ?? null,
            'new_initial_reading'
        );

        $reason = trim(
            (string) ($data['reason'] ?? '')
        );

        if (
            mb_strlen($reason) < 5
            || mb_strlen($reason) > 1000
        ) {
            throw ValidationException::withMessages([
                'reason' => 'The replacement reason must contain between 5 and 1000 characters.',
            ]);
        }

        return DB::transaction(function () use (
            $oldMeterNumber,
            $newMeterNumber,
            $replacementDate,
            $oldFinalReading,
            $newInitialReading,
            $reason,
            $actor,
            $ipAddress
        ) {
            // Serialize all changes for the stable connection before meter records.
            $identity = Concessionaire::query()->find($oldMeterNumber);
            if (! $identity) {
                throw ValidationException::withMessages(['old_meter_number' => 'The old meter does not exist.']);
            }
            $connection = ServiceConnection::query()->lockForUpdate()->findOrFail($identity->service_connection_id);
            $oldMeter = Concessionaire::query()->lockForUpdate()->findOrFail($oldMeterNumber);
            if ($oldMeter->status !== MeterStatus::ACTIVE || $connection->status !== ConnectionStatus::ACTIVE) {
                throw ValidationException::withMessages(['old_meter_number' => 'Replacement requires one active current meter on an active connection.']);
            }
            if (Concessionaire::query()->whereKey($newMeterNumber)->exists()
                || MeterReplacement::query()->where('new_meter_number', $newMeterNumber)->orWhere('old_meter_number', $newMeterNumber)->exists()) {
                throw ValidationException::withMessages(['new_meter_number' => 'This meter number has already been used.']);
            }
            if ($connection->concessionaires()->where('status', '!=', MeterStatus::REPLACED->value)->count() !== 1) {
                throw ValidationException::withMessages(['old_meter_number' => 'Resolve conflicting current meter registrations before replacement.']);
            }
            if (MeterReplacement::query()->where('old_meter_number', $oldMeterNumber)->exists()) {
                throw ValidationException::withMessages(['old_meter_number' => 'This meter already has a replacement record.']);
            }
            $date = $replacementDate->toDateString();
            if ($date <= $oldMeter->installation_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['replacement_date' => 'The replacement date must follow installation.']);
            }

            // Preserve the historically applicable classification. Do not drop
            // future changes on the replaced meter or invent missing history.
            $period = $replacementDate->format('Y-m-01');
            if (ClassificationHistory::query()->where('meter_number', $oldMeterNumber)
                ->whereDate('effective_period', '>', $period)->exists()) {
                throw ValidationException::withMessages(['replacement_date' => 'Review scheduled classification changes before replacing this meter.']);
            }
            $classification = $this->classifications->resolveForPeriod($oldMeterNumber, $period);

            $final = $this->lifecycleReadings->recordFinal($oldMeter, $actor,
                ReadingType::REPLACEMENT_FINAL, $date, $this->fromMilli($oldFinalReading), $reason, 'old_final_reading');

            $oldMeter->update(['status' => MeterStatus::REPLACED]);
            $newMeter = Concessionaire::create([
                ...$oldMeter->only(['service_connection_id', 'first_name', 'middle_name', 'last_name', 'establishment_name', 'contact_number']),
                'meter_number' => $newMeterNumber,
                'classification_id' => $classification->id,
                'installation_date' => $date,
                'initial_reading' => $this->fromMilli($newInitialReading),
                'status' => MeterStatus::ACTIVE,
                'registered_by' => $actor->id,
                'registered_at' => now(),
            ]);
            $this->classifications->recordInitialAssignment($newMeter, $actor);
            $baseline = $this->readings->createBaseline(ReadingType::INITIAL, [
                'meter_number' => $newMeterNumber,
                'reading_date' => $date,
                'remarks' => $reason,
            ], $actor, $ipAddress);

            $replacement = MeterReplacement::create([
                'service_connection_id' => $connection->id,
                'old_meter_number' => $oldMeterNumber,
                'new_meter_number' => $newMeterNumber,
                'final_reading_id' => $final->id,
                'baseline_reading_id' => $baseline->id,
                'replacement_date' => $date,
                'old_final_reading' => $this->fromMilli($oldFinalReading),
                'new_initial_reading' => $this->fromMilli($newInitialReading),
                'reason' => $reason,
                'recorded_by' => $actor->id,
            ]);

            // Record audit history.
            $this->auditService->record(
                $actor,
                'CREATE',
                'METER_REPLACEMENT',
                $replacement->id,
                'Meter replacement recorded.',
                null,
                [
                    'old_meter_number' => $oldMeterNumber,
                    'new_meter_number' => $newMeterNumber,
                    'replacement_date' => $replacementDate->toDateString(),
                    'final_reading_id' => $final->id,
                    'baseline_reading_id' => $baseline->id,
                    'old_final_reading' => $this->fromMilli(
                        $oldFinalReading
                    ),
                    'new_initial_reading' => $this->fromMilli(
                        $newInitialReading
                    ),
                    'reason' => $reason,
                ],
                $reason,
                $ipAddress
            );

            return $replacement;
        }, 3);
    }

    /**
     * Parse and validate a date.
     */
    private function parseDate(mixed $value): Carbon
    {
        if (
            ! is_string($value)
            || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
        ) {
            throw ValidationException::withMessages([
                'replacement_date' => 'A valid replacement date is required.',
            ]);
        }

        try {
            $date = Carbon::createFromFormat(
                '!Y-m-d',
                $value
            );
        } catch (\Throwable) {
            $date = false;
        }

        if (
            ! $date
            || $date->format('Y-m-d') !== $value
        ) {
            throw ValidationException::withMessages([
                'replacement_date' => 'The replacement date is invalid.',
            ]);
        }

        return $date;
    }

    /**
     * Convert a nonnegative decimal reading to integer thousandths.
     */
    private function toMilli(
        mixed $value,
        string $field
    ): int {
        $value = trim((string) $value);

        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/', $value)) {
            throw ValidationException::withMessages([
                $field => 'The reading must be a nonnegative number with up to three decimal places.',
            ]);
        }

        [$whole, $fraction] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );

        return ((int) $whole * 1000)
            + (int) str_pad($fraction, 3, '0');
    }

    /**
     * Convert integer thousandths to a decimal string.
     */
    private function fromMilli(int $value): string
    {
        return sprintf(
            '%d.%03d',
            intdiv($value, 1000),
            $value % 1000
        );
    }
}
