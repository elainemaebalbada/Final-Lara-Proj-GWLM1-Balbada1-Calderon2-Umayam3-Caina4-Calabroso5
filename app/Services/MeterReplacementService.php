<?php

namespace App\Services;

use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Models\Concessionaire;
use App\Models\MeterReading;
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
        private readonly AuditService $auditService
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
            // Acquire connection locks in stable order before either meter.
            $connectionIds = Concessionaire::query()
                ->whereIn('meter_number', [$oldMeterNumber, $newMeterNumber])
                ->distinct()
                ->pluck('service_connection_id');
            ServiceConnection::query()
                ->whereIn('id', $connectionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Lock both meters to prevent concurrent replacements.
            $meters = Concessionaire::query()
                ->whereIn('meter_number', [
                    $oldMeterNumber,
                    $newMeterNumber,
                ])
                ->orderBy('meter_number')
                ->lockForUpdate()
                ->get()
                ->keyBy('meter_number');

            $oldMeter = $meters->get($oldMeterNumber);
            $newMeter = $meters->get($newMeterNumber);

            if (! $oldMeter || ! $newMeter) {
                throw ValidationException::withMessages([
                    'old_meter_number' => 'One or both meter numbers do not exist.',
                ]);
            }

            // Validate old meter.
            if ($oldMeter->status !== MeterStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'old_meter_number' => 'Only active meters can be replaced.',
                ]);
            }

            // Validate replacement meter.
            if ($newMeter->status !== MeterStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'new_meter_number' => 'The replacement meter must be active.',
                ]);
            }

            // Both meters must belong to the same service connection.
            if (
                $oldMeter->service_connection_id
                !== $newMeter->service_connection_id
            ) {
                throw ValidationException::withMessages([
                    'new_meter_number' => 'Both meters must belong to the same service connection.',
                ]);
            }

            // Validate replacement date against installation dates.
            if (
                $replacementDate->lt(
                    $oldMeter->installation_date
                )
                || $replacementDate->lt(
                    $newMeter->installation_date
                )
            ) {
                throw ValidationException::withMessages([
                    'replacement_date' => 'The replacement date cannot precede either meter installation date.',
                ]);
            }

            // Prevent duplicate replacement records.
            $duplicate = MeterReplacement::query()
                ->where(function ($query) use (
                    $oldMeterNumber,
                    $newMeterNumber
                ) {
                    $query->where(
                        'old_meter_number',
                        $oldMeterNumber
                    )->orWhere(
                        'new_meter_number',
                        $newMeterNumber
                    );
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'old_meter_number' => 'One of these meters already has a replacement record.',
                ]);
            }

            // Ensure the replacement meter has no existing readings.
            $newMeterHasReadings = MeterReading::query()
                ->where('meter_number', $newMeterNumber)
                ->exists();

            if ($newMeterHasReadings) {
                throw ValidationException::withMessages([
                    'new_meter_number' => 'The replacement meter already has reading records.',
                ]);
            }

            // Get the latest accepted reading of the old meter.
            $latestReading = MeterReading::query()
                ->where('meter_number', $oldMeterNumber)
                ->whereIn('status', [
                    ReadingStatus::SUBMITTED->value,
                    ReadingStatus::BILLED->value,
                ])
                ->where('is_abnormal', false)
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->first();

            $minimumFinalReading = $latestReading
                ? $this->toMilli(
                    $latestReading->current_reading,
                    'old_final_reading'
                )
                : $this->toMilli(
                    $oldMeter->initial_reading,
                    'old_final_reading'
                );

            if ($oldFinalReading < $minimumFinalReading) {
                throw ValidationException::withMessages([
                    'old_final_reading' => 'The final reading cannot be lower than the latest accepted meter reading.',
                ]);
            }

            // Create the replacement history record.
            $replacement = MeterReplacement::create([
                'old_meter_number' => $oldMeterNumber,
                'new_meter_number' => $newMeterNumber,
                'replacement_date' => $replacementDate->toDateString(),
                'old_final_reading' => $this->fromMilli(
                    $oldFinalReading
                ),
                'new_initial_reading' => $this->fromMilli(
                    $newInitialReading
                ),
                'reason' => $reason,
                'recorded_by' => $actor->id,
            ]);

            // Mark the old meter as replaced.
            $oldMeter->update([
                'status' => MeterStatus::REPLACED,
            ]);

            // The new meter remains active.
            // Its initial reading is preserved in the replacement record.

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
