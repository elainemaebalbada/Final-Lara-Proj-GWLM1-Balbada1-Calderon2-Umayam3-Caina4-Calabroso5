<?php

namespace App\Services;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Concessionaire;
use App\Models\ConnectionStatusHistory;
use App\Models\MeterReading;
use App\Models\OwnershipHistory;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Support\BillingPeriod;
use App\Support\WaterOperationsAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MeterReadingService
{
    public function __construct(
        private readonly AuditService $auditService
    ) {
    }

    /**
     * Retrieve candidates for the billing preview.
     *
     * This is not final bill authorization: the billing service must recheck
     * readings, history, coverage and duplicate billing under connection locks.
     *
     * @return Collection<int, MeterReading>
     */
    public function getBillableReadings(
        string $billingPeriod,
        User $actor,
        ?int $serviceConnectionId = null
    ): Collection {
        abort_unless(
            $actor->exists && $actor->isActive() && ! $actor->requiresPasswordChange()
            && ($actor->isAdmin() || $actor->isTreasurer()),
            403
        );

        if (! BillingPeriod::isValidDate($billingPeriod)
            || ! str_ends_with($billingPeriod, '-01')
            || $billingPeriod > now('Asia/Manila')->startOfMonth()->toDateString()) {
            throw ValidationException::withMessages([
                'billing_period' => 'Select a valid, non-future billing month.',
            ]);
        }

        $types = array_map(
            static fn (ReadingType $type): string => $type->value,
            array_filter(ReadingType::cases(), static fn (ReadingType $type): bool => $type->isBillable())
        );

        return MeterReading::query()
            ->with(['concessionaire.serviceConnection', 'previousReading'])
            ->whereDate('billing_period', $billingPeriod)
            ->whereDate('reading_date', '<=', now('Asia/Manila')->toDateString())
            ->where('status', ReadingStatus::SUBMITTED->value)
            ->where('is_abnormal', false)
            ->whereIn('reading_type', $types)
            ->whereNotNull('previous_reading')
            ->whereNotNull('consumption')
            ->where('consumption', '>=', 0)
            ->whereColumn('current_reading', '>=', 'previous_reading')
            ->whereHas('concessionaire', function ($query) use ($serviceConnectionId) {
                if ($serviceConnectionId !== null) {
                    $query->where('service_connection_id', $serviceConnectionId);
                }
            })
            ->orderBy('meter_number')
            ->orderBy('reading_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Create a regular meter-reading draft.
     *
     * Previous reading and consumption are calculated
     * exclusively by the server.
     */
    public function createDraft(
        array $data,
        User $actor,
        ?string $ipAddress = null
    ): MeterReading {
        if ($actor->exists) {
            abort_unless(WaterOperationsAccess::allows($actor, 'record'), 403);
        }

        if (! $actor->exists) {
            throw new InvalidArgumentException(
                'A persisted employee is required.'
            );
        }

        $meterNumber = trim((string) ($data['meter_number'] ?? ''));

        $billingPeriod = $this->parseDate(
            $data['billing_period'] ?? null,
            'billing_period'
        );

        $readingDate = $this->parseDate(
            $data['reading_date'] ?? null,
            'reading_date'
        );

        $currentReading = $this->toMilli(
            $data['current_reading'] ?? null,
            'current_reading'
        );

        $remarks = isset($data['remarks'])
            ? trim((string) $data['remarks'])
            : null;

        if ($meterNumber === '' || strlen($meterNumber) > 50) {
            throw ValidationException::withMessages([
                'meter_number' => 'A valid meter number is required.',
            ]);
        }

        if ($billingPeriod->day !== 1) {
            throw ValidationException::withMessages([
                'billing_period' => 'The billing period must be the first day of its month.',
            ]);
        }

        if ($billingPeriod->toDateString() > now('Asia/Manila')->startOfMonth()->toDateString()) {
            throw ValidationException::withMessages([
                'billing_period' => 'Future billing periods are not allowed.',
            ]);
        }

        if ($readingDate->toDateString() > now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages([
                'reading_date' => 'Future reading dates are not allowed.',
            ]);
        }

        if ($remarks !== null && mb_strlen($remarks) > 5000) {
            throw ValidationException::withMessages([
                'remarks' => 'Remarks must not exceed 5000 characters.',
            ]);
        }

        return DB::transaction(function () use (
            $meterNumber,
            $billingPeriod,
            $readingDate,
            $currentReading,
            $remarks,
            $actor,
            $ipAddress
        ) {
            [$meter, $connection] = $this->lockMeterAndConnection($meterNumber);

            if ($meter->status !== MeterStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'meter_number' => 'Only active meters can receive regular readings.',
                ]);
            }

            if ($connection->status !== ConnectionStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'meter_number' => 'The service connection must be active before recording regular readings.',
                ]);
            }

            if (
                $meter->installation_date === null
                || $readingDate->lt(
                    $meter->installation_date->startOfDay()
                )
            ) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The reading date cannot precede meter installation.',
                ]);
            }

            // A linked lifecycle event starts a distinct observation segment.
            // The old regular reading stays immutable; a new segment must not
            // bypass the duplicate guard by supplying its own identifier.
            $reconnection = ConnectionStatusHistory::query()
                ->where('service_connection_id', $connection->id)->where('meter_number', $meterNumber)
                ->where('new_status', ConnectionStatus::ACTIVE->value)
                ->whereNotNull('baseline_reading_id')->orderByDesc('id')->first();
            $transfer = OwnershipHistory::query()
                ->where('service_connection_id', $connection->id)->where('meter_number', $meterNumber)
                ->where('status', OwnershipHistory::COMPLETED)
                ->where('new_ownership_version', $connection->current_ownership_version)->first();
            $anchorIds = array_filter([$reconnection?->baseline_reading_id, $transfer?->final_reading_id]);
            $anchor = MeterReading::query()->whereIn('id', $anchorIds)
                ->where('meter_number', $meterNumber)->where('is_abnormal', false)
                ->whereIn('status', [ReadingStatus::SUBMITTED->value, ReadingStatus::BILLED->value])
                ->orderByDesc('reading_date')->orderByDesc('id')->first();
            $segmentId = $anchor?->id ?? 0;
            if ($anchor && ($readingDate->toDateString() <= $anchor->reading_date->toDateString()
                || $billingPeriod->toDateString() < $anchor->reading_date->format('Y-m-01')
                || ($transfer && $readingDate->toDateString() <= $transfer->effective_date->toDateString()))) {
                throw ValidationException::withMessages(['reading_date' => 'The regular observation must follow the authorized lifecycle transition.']);
            }

            // Prevent duplicate effective regular readings within this segment.
            $duplicate = MeterReading::query()
                ->where('meter_number', $meterNumber)
                ->whereDate('billing_period', $billingPeriod->toDateString())
                ->where('regular_segment_id', $segmentId)
                ->where('reading_type', ReadingType::REGULAR->value)
                ->where('status', '!=', ReadingStatus::VOIDED->value)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'billing_period' => 'A regular reading already exists for this meter and billing period.',
                ]);
            }

            // Prevent inserting an earlier period after a later one.
            $laterReadingExists = MeterReading::query()
                ->where('meter_number', $meterNumber)
                ->where('reading_type', ReadingType::REGULAR->value)
                ->whereDate('billing_period', '>', $billingPeriod->toDateString())
                ->where('status', '!=', ReadingStatus::VOIDED->value)
                ->exists();

            if ($laterReadingExists) {
                throw ValidationException::withMessages([
                    'billing_period' => 'An earlier billing period cannot be inserted after a later effective reading.',
                ]);
            }

            // Resolve earlier draft or flagged regular readings first.
            $unresolvedReadingExists = MeterReading::query()
                ->where('meter_number', $meterNumber)
                ->where('reading_type', ReadingType::REGULAR->value)
                ->whereDate('billing_period', '<', $billingPeriod->toDateString())
                ->whereIn('status', [
                    ReadingStatus::DRAFT->value,
                    ReadingStatus::FLAGGED->value,
                ])
                ->exists();

            if ($unresolvedReadingExists) {
                throw ValidationException::withMessages([
                    'billing_period' => 'Resolve earlier draft or flagged readings before recording a subsequent reading.',
                ]);
            }

            /*
             * Find the latest effective preceding reading.
             *
             * Initial and reconnection baselines are included.
             * Regular readings must belong to earlier periods.
             */
            $previous = MeterReading::query()
                ->where('meter_number', $meterNumber)
                ->whereIn('status', [
                    ReadingStatus::SUBMITTED->value,
                    ReadingStatus::BILLED->value,
                ])
                ->whereDate('reading_date', '<', $readingDate->toDateString())
                ->where(function ($query) use ($billingPeriod, $anchor) {
                    $query->whereIn('reading_type', [
                        ReadingType::INITIAL->value,
                        ReadingType::RECONNECTION->value,
                    ])
                    ->orWhere(function ($regular) use ($billingPeriod) {
                        $regular
                            ->where('reading_type', ReadingType::REGULAR->value)
                            ->whereDate('billing_period', '<', $billingPeriod->toDateString());
                    });
                    if ($anchor) {
                        $query->orWhere('id', $anchor->id);
                    }
                })
                ->where('is_abnormal', false)
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($previous !== null) {
                $previousValue = $this->toMilli(
                    $previous->current_reading,
                    'previous_reading'
                );

                $previousReadingDate = $previous->reading_date;
                $previousReadingId = $previous->id;
            } else {
                // Original installation baseline.
                $previousValue = $this->toMilli(
                    $meter->initial_reading,
                    'previous_reading'
                );

                $previousReadingDate = $meter->installation_date;
                $previousReadingId = null;
            }

            if (
                $previousReadingDate !== null
                && $readingDate->lte(
                    Carbon::parse($previousReadingDate)->startOfDay()
                )
            ) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The reading date must be later than the previous effective reading date.',
                ]);
            }

            if ($currentReading < $previousValue) {
                throw ValidationException::withMessages([
                    'current_reading' => 'The current reading cannot be lower than the previous reading.',
                ]);
            }

            $consumption = $currentReading - $previousValue;

            // Retrieve the three previous valid regular periods.
            $history = MeterReading::query()
                ->where('meter_number', $meterNumber)
                ->where('reading_type', ReadingType::REGULAR->value)
                ->whereDate('billing_period', '<', $billingPeriod->toDateString())
                ->whereIn('status', [
                    ReadingStatus::SUBMITTED->value,
                    ReadingStatus::BILLED->value,
                ])
                ->where('is_abnormal', false)
                ->orderByDesc('billing_period')
                ->orderByDesc('id')
                ->limit(3)
                ->get();

            $isAbnormal = false;

            if ($history->count() === 3) {
                $historyTotal = 0;

                foreach ($history as $historicalReading) {
                    $historyTotal += $this->toMilli(
                        $historicalReading->consumption,
                        'historical_consumption'
                    );
                }

                // Current consumption > twice the three-period average.
                if (
                    $historyTotal > 0
                    && ($consumption * 3) > ($historyTotal * 2)
                ) {
                    $isAbnormal = true;
                }
            }

            $reading = MeterReading::create([
                'meter_number' => $meterNumber,
                'billing_period' => $billingPeriod->toDateString(),
                'reading_type' => ReadingType::REGULAR,
                'regular_segment_id' => $segmentId,
                'previous_reading_id' => $previousReadingId,
                'previous_reading' => $this->fromMilli($previousValue),
                'current_reading' => $this->fromMilli($currentReading),
                'consumption' => $this->fromMilli($consumption),
                'reading_date' => $readingDate->toDateString(),
                'status' => ReadingStatus::DRAFT,
                'is_abnormal' => $isAbnormal,
                'remarks' => $remarks,
                'recorded_by' => $actor->id,
            ]);

            $this->auditService->record(
                $actor,
                'CREATE',
                'METER_READING',
                $reading->id,
                'Meter reading draft created.',
                null,
                [
                    'meter_number' => $meterNumber,
                    'billing_period' => $billingPeriod->toDateString(),
                    'previous_reading' => $this->fromMilli($previousValue),
                    'current_reading' => $this->fromMilli($currentReading),
                    'consumption' => $this->fromMilli($consumption),
                    'is_abnormal' => $isAbnormal,
                    'status' => ReadingStatus::DRAFT->value,
                ],
                null,
                $ipAddress
            );

            return $reading;
        }, 3);
    }

    /**
     * Record an initial meter baseline.
     *
     * Reconnection baselines must use reconnect().
     */
    public function createBaseline(
        ReadingType $type,
        array $data,
        User $actor,
        ?string $ipAddress = null
    ): MeterReading {
        if ($actor->exists) {
            abort_unless(WaterOperationsAccess::allows($actor, 'record'), 403);
        }

        if ($type === ReadingType::RECONNECTION) {
            throw new InvalidArgumentException(
                'Use reconnect() to record a reconnection baseline.'
            );
        }

        if ($type !== ReadingType::INITIAL) {
            throw new InvalidArgumentException(
                'Only INITIAL readings can be recorded using createBaseline().'
            );
        }

        if (! $actor->exists) {
            throw new InvalidArgumentException(
                'A persisted employee is required.'
            );
        }

        $meterNumber = trim((string) ($data['meter_number'] ?? ''));

        $readingDate = $this->parseDate(
            $data['reading_date'] ?? null,
            'reading_date'
        );

        if ($meterNumber === '' || strlen($meterNumber) > 50) {
            throw ValidationException::withMessages([
                'meter_number' => 'A valid meter number is required.',
            ]);
        }

        if ($readingDate->toDateString() > now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages([
                'reading_date' => 'Future reading dates are not allowed.',
            ]);
        }

        return DB::transaction(function () use (
            $meterNumber,
            $readingDate,
            $data,
            $actor,
            $ipAddress
        ) {
            [$meter, $connection] = $this->lockMeterAndConnection($meterNumber);

            if ($meter->status !== MeterStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'meter_number' => 'Only active meters can receive an initial baseline.',
                ]);
            }

            if ($connection->status !== ConnectionStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'meter_number' => 'The service connection must be active before recording an initial baseline.',
                ]);
            }

            if (
                $meter->installation_date === null
                || $readingDate->lt($meter->installation_date->startOfDay())
            ) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The initial baseline date cannot precede meter installation.',
                ]);
            }

            $exists = MeterReading::query()
                ->where('meter_number', $meterNumber)
                ->where('reading_type', ReadingType::INITIAL->value)
                ->where('status', '!=', ReadingStatus::VOIDED->value)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'meter_number' => 'An initial baseline already exists for this meter.',
                ]);
            }

            // Original baseline comes from the registered meter record.
            $currentReading = $this->toMilli(
                $meter->initial_reading,
                'current_reading'
            );

            $remarks = isset($data['remarks'])
                ? trim((string) $data['remarks'])
                : null;

            if ($remarks !== null && mb_strlen($remarks) > 5000) {
                throw ValidationException::withMessages([
                    'remarks' => 'Remarks must not exceed 5000 characters.',
                ]);
            }

            $reading = MeterReading::create([
                'meter_number' => $meterNumber,
                'billing_period' => null,
                'reading_type' => ReadingType::INITIAL,
                'previous_reading_id' => null,
                'previous_reading' => null,
                'current_reading' => $this->fromMilli($currentReading),
                'consumption' => null,
                'reading_date' => $readingDate->toDateString(),
                'status' => ReadingStatus::SUBMITTED,
                'is_abnormal' => false,
                'remarks' => $remarks,
                'recorded_by' => $actor->id,
            ]);

            $this->auditService->record(
                $actor,
                'CREATE',
                'METER_READING',
                $reading->id,
                'Initial baseline recorded.',
                null,
                [
                    'meter_number' => $meterNumber,
                    'reading_type' => ReadingType::INITIAL->value,
                    'current_reading' => $this->fromMilli($currentReading),
                    'reading_date' => $readingDate->toDateString(),
                    'status' => ReadingStatus::SUBMITTED->value,
                ],
                $remarks,
                $ipAddress
            );

            return $reading;
        }, 3);
    }

    /**
     * Record and authorize a reconnection.
     *
     * An increase in the meter reading while disconnected
     * is flagged for administrator review.
     *
     * The connection remains disconnected when flagged.
     */
    public function reconnect(
        array $data,
        User $actor,
        string $reason,
        ?string $ipAddress = null
    ): MeterReading {
        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);

        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A reason between 5 and 1000 characters is required.',
            ]);
        }

        $meterNumber = trim((string) ($data['meter_number'] ?? ''));

        $readingDate = $this->parseDate(
            $data['reading_date'] ?? null,
            'reading_date'
        );

        $currentReading = $this->toMilli(
            $data['current_reading'] ?? null,
            'current_reading'
        );

        if ($meterNumber === '' || strlen($meterNumber) > 50) {
            throw ValidationException::withMessages([
                'meter_number' => 'A valid meter number is required.',
            ]);
        }

        if ($readingDate->toDateString() > now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages([
                'reading_date' => 'Future reading dates are not allowed.',
            ]);
        }

        return DB::transaction(function () use (
            $meterNumber,
            $readingDate,
            $currentReading,
            $reason,
            $actor,
            $ipAddress
        ) {
            [$meter, $connection] = $this->lockMeterAndConnection($meterNumber);

            if (
                $meter->status !== MeterStatus::DISCONNECTED
                || $connection->status !== ConnectionStatus::DISCONNECTED
            ) {
                throw ValidationException::withMessages([
                    'meter_number' => 'Both the meter and service connection must be disconnected before reconnection.',
                ]);
            }

            // Only the latest disconnected lifecycle can authorize a baseline.
            $finalReading = $this->currentDisconnectionFinal($meter, $connection);
            $latest = $this->latestEffectiveObservation($meter);
            if (! $latest || (int) $latest->id !== (int) $finalReading->id) {
                throw ValidationException::withMessages([
                    'reading_type' => 'Resolve the existing observation or pending reconnection for this disconnection first.',
                ]);
            }

            // Reconnection must happen after the final reading.
            if (
                $readingDate->lte(
                    Carbon::parse($finalReading->reading_date)->startOfDay()
                )
            ) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The reconnection reading must be later than the disconnection final reading.',
                ]);
            }

            if (
                $meter->installation_date !== null
                && $readingDate->lt($meter->installation_date->startOfDay())
            ) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The reconnection date cannot precede meter installation.',
                ]);
            }

            $previousValue = $this->toMilli(
                $finalReading->current_reading,
                'previous_reading'
            );

            if ($currentReading < $previousValue) {
                throw ValidationException::withMessages([
                    'current_reading' => 'The reconnection reading cannot be lower than the disconnection final reading.',
                ]);
            }

            /*
             * Unexpected movement:
             * Any increase while disconnected requires review.
             */
            $unexpectedMovement = $currentReading > $previousValue;

            $newStatus = $unexpectedMovement
                ? ReadingStatus::FLAGGED
                : ReadingStatus::SUBMITTED;

            $reading = MeterReading::create([
                'meter_number' => $meterNumber,
                'billing_period' => null,
                'reading_type' => ReadingType::RECONNECTION,
                'previous_reading_id' => $finalReading->id,
                'previous_reading' => $this->fromMilli($previousValue),
                'current_reading' => $this->fromMilli($currentReading),
                'consumption' => null,
                'reading_date' => $readingDate->toDateString(),
                'status' => $newStatus,
                'is_abnormal' => $unexpectedMovement,
                'remarks' => $reason,
                'recorded_by' => $actor->id,
                'verified_by' => $unexpectedMovement ? null : $actor->id,
                'verified_at' => $unexpectedMovement ? null : now(),
            ]);

            $this->auditService->record(
                $actor,
                'RECONNECTION_BASELINE',
                'METER_READING',
                $reading->id,
                'Reconnection baseline recorded.',
                null,
                [
                    'meter_number' => $meterNumber,
                    'reading_type' => ReadingType::RECONNECTION->value,
                    'previous_reading' => $this->fromMilli($previousValue),
                    'current_reading' => $this->fromMilli($currentReading),
                    'consumption' => null,
                    'is_abnormal' => $unexpectedMovement,
                    'status' => $newStatus->value,
                ],
                $reason,
                $ipAddress
            );

            // Activate only when no unexpected movement exists.
            if (! $unexpectedMovement) {
                $this->activateAfterReconnection(
                    $meter,
                    $connection,
                    $reading,
                    $actor,
                    $reason,
                    $ipAddress
                );
            }

            return $reading->fresh();
        }, 3);
    }

    /**
     * Complete reconnection after an abnormal baseline
     * has been reviewed and its flag cleared.
     */
    public function completeReconnection(
        MeterReading $meterReading,
        User $actor,
        string $reason,
        ?string $ipAddress = null
    ): MeterReading {
        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);

        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A reason between 5 and 1000 characters is required.',
            ]);
        }

        return DB::transaction(function () use (
            $meterReading,
            $actor,
            $reason,
            $ipAddress
        ) {
            [$reading, $meter, $connection] = $this->lockReadingContext($meterReading);

            if (
                $reading->reading_type !== ReadingType::RECONNECTION
                || $reading->status !== ReadingStatus::SUBMITTED
                || $reading->is_abnormal
                || $reading->verified_by === null
                || $reading->verified_at === null
            ) {
                throw ValidationException::withMessages([
                    'status' => 'A submitted and verified reconnection baseline is required.',
                ]);
            }

            if (
                $meter->status !== MeterStatus::DISCONNECTED
                || $connection->status !== ConnectionStatus::DISCONNECTED
            ) {
                throw ValidationException::withMessages([
                    'status' => 'The meter and service connection must remain disconnected until reconnection is completed.',
                ]);
            }

            $finalReading = $this->currentDisconnectionFinal($meter, $connection);
            $latest = $this->latestEffectiveObservation($meter);
            if (! $latest || (int) $latest->id !== (int) $reading->id
                || (int) $reading->previous_reading_id !== (int) $finalReading->id
                || $reading->reading_date->format('Y-m-d') <= $finalReading->reading_date->format('Y-m-d')
                || $reading->reading_date->format('Y-m-d') > now('Asia/Manila')->toDateString()
                || $reading->billing_period !== null || $reading->consumption !== null
                || $this->toMilli($reading->previous_reading, 'previous_reading') !== $this->toMilli($finalReading->current_reading, 'previous_reading')
                || $this->toMilli($reading->current_reading, 'current_reading') < $this->toMilli($finalReading->current_reading, 'previous_reading')) {
                throw ValidationException::withMessages([
                    'status' => 'The verified baseline must be the latest observation linked to the current disconnection.',
                ]);
            }

            $this->activateAfterReconnection(
                $meter,
                $connection,
                $reading,
                $actor,
                $reason,
                $ipAddress
            );

            return $reading->fresh();
        }, 3);
    }

    /**
     * Resolve actual final evidence from the current status transition.
     * The connection and meter locks must already be held.
     */
    private function currentDisconnectionFinal(Concessionaire $meter, ServiceConnection $connection): MeterReading
    {
        $history = ConnectionStatusHistory::query()
            ->where('service_connection_id', $connection->id)
            ->orderByDesc('effective_at')->orderByDesc('id')
            ->lockForUpdate()->first();

        $final = $history?->final_reading_id
            ? MeterReading::query()->whereKey($history->final_reading_id)->lockForUpdate()->first()
            : null;

        if (! $history || $history->new_status !== ConnectionStatus::DISCONNECTED->value
            || $history->meter_number !== $meter->meter_number
            || ! $final || $final->meter_number !== $meter->meter_number
            || $final->reading_type !== ReadingType::DISCONNECTION_FINAL
            || ! in_array($final->status, [ReadingStatus::SUBMITTED, ReadingStatus::BILLED], true)
            || $final->is_abnormal) {
            throw ValidationException::withMessages([
                'reading_type' => 'The current disconnection must have linked, valid final reading evidence. Review legacy records; do not estimate.',
            ]);
        }

        return $final;
    }

    private function latestEffectiveObservation(Concessionaire $meter): ?MeterReading
    {
        return MeterReading::query()
            ->where('meter_number', $meter->meter_number)
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->orderByDesc('reading_date')->orderByDesc('id')
            ->lockForUpdate()->first();
    }

    /**
     * Synchronize meter and service connection activation.
     *
     * This method must only be called inside a transaction.
     */
    private function activateAfterReconnection(
        Concessionaire $meter,
        ServiceConnection $connection,
        MeterReading $reading,
        User $actor,
        string $reason,
        ?string $ipAddress
    ): void {
        if (
            $meter->status !== MeterStatus::DISCONNECTED
            || $connection->status !== ConnectionStatus::DISCONNECTED
        ) {
            throw ValidationException::withMessages([
                'status' => 'Both records must be disconnected before activation.',
            ]);
        }

        if (
            $reading->reading_type !== ReadingType::RECONNECTION
            || $reading->status !== ReadingStatus::SUBMITTED
            || $reading->is_abnormal
        ) {
            throw ValidationException::withMessages([
                'status' => 'Only a valid submitted reconnection baseline can activate the connection.',
            ]);
        }

        $meter->status = MeterStatus::ACTIVE;
        $meter->save();

        $connection->status = ConnectionStatus::ACTIVE;
        $connection->save();

        // Preserve the previous and new connection statuses.
        ConnectionStatusHistory::create([
            'service_connection_id' => $connection->id,
            'meter_number' => $meter->meter_number,
            'baseline_reading_id' => $reading->id,
            'previous_status' => ConnectionStatus::DISCONNECTED->value,
            'new_status' => ConnectionStatus::ACTIVE->value,
            'effective_at' => now(),
            'reason' => $reason,
            'authorized_by' => $actor->id,
        ]);

        $this->auditService->record(
            $actor,
            'RECONNECTION',
            'SERVICE_CONNECTION',
            $connection->id,
            'Service connection and meter successfully reconnected.',
            [
                'service_connection_status' => ConnectionStatus::DISCONNECTED->value,
                'meter_status' => MeterStatus::DISCONNECTED->value,
            ],
            [
                'service_connection_status' => ConnectionStatus::ACTIVE->value,
                'meter_status' => MeterStatus::ACTIVE->value,
                'reconnection_reading_id' => $reading->id,
                'disconnection_final_reading_id' => $reading->previous_reading_id,
            ],
            $reason,
            $ipAddress
        );
    }

    /**
     * Submit a draft reading.
     *
     * Abnormal readings automatically become FLAGGED.
     */
    public function submit(
        MeterReading $meterReading,
        User $actor,
        ?string $ipAddress = null
    ): MeterReading {
        abort_unless(WaterOperationsAccess::allows($actor, 'record'), 403);

        return DB::transaction(function () use (
            $meterReading,
            $actor,
            $ipAddress
        ) {
            [$reading] = $this->lockReadingContext($meterReading);

            if ($reading->status !== ReadingStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft readings can be submitted.',
                ]);
            }

            $oldStatus = $reading->status;

            $newStatus = $reading->is_abnormal
                ? ReadingStatus::FLAGGED
                : ReadingStatus::SUBMITTED;

            $reading->status = $newStatus;
            $reading->save();

            $this->auditService->record(
                $actor,
                'SUBMIT',
                'METER_READING',
                $reading->id,
                $newStatus === ReadingStatus::FLAGGED
                    ? 'Meter reading submitted and flagged for abnormal consumption.'
                    : 'Meter reading submitted successfully.',
                [
                    'status' => $oldStatus->value,
                ],
                [
                    'status' => $newStatus->value,
                ],
                null,
                $ipAddress
            );

            return $reading->fresh();
        }, 3);
    }

    /**
     * Clear an abnormal-consumption flag.
     *
     * Administrator authorization and a documented
     * reason are required.
     *
     * This method does not activate disconnected meters.
     */
    public function clearFlag(
        MeterReading $meterReading,
        User $actor,
        string $reason,
        ?string $ipAddress = null
    ): MeterReading {
        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);

        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A reason between 5 and 1000 characters is required.',
            ]);
        }

        return DB::transaction(function () use (
            $meterReading,
            $actor,
            $reason,
            $ipAddress
        ) {
            [$reading] = $this->lockReadingContext($meterReading);

            if (
                $reading->status !== ReadingStatus::FLAGGED
                || ! $reading->is_abnormal
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Only abnormal flagged readings can be cleared.',
                ]);
            }

            $oldValues = [
                'status' => $reading->status->value,
                'is_abnormal' => $reading->is_abnormal,
            ];

            $reading->status = ReadingStatus::SUBMITTED;
            $reading->is_abnormal = false;
            $reading->verified_by = $actor->id;
            $reading->verified_at = now();
            $reading->save();

            $this->auditService->record(
                $actor,
                'CLEAR_ABNORMAL_FLAG',
                'METER_READING',
                $reading->id,
                'Administrator cleared abnormal consumption flag.',
                $oldValues,
                [
                    'status' => ReadingStatus::SUBMITTED->value,
                    'is_abnormal' => false,
                    'verified_by' => $actor->id,
                ],
                $reason,
                $ipAddress
            );

            return $reading->fresh();
        }, 3);
    }

    /**
     * Serialize water and financial writes using the shared connection first.
     * Meter identity and connection assignment are stable; recheck after locks.
     * @return array{Concessionaire, ServiceConnection}
     */
    private function lockMeterAndConnection(string $meterNumber): array
    {
        $identity = Concessionaire::query()->findOrFail($meterNumber);
        $connection = ServiceConnection::query()
            ->lockForUpdate()
            ->findOrFail($identity->service_connection_id);
        $meter = Concessionaire::query()->lockForUpdate()->findOrFail($meterNumber);
        OwnershipTransferService::assertNoPending($connection->id);

        if ((int) $meter->service_connection_id !== (int) $connection->id) {
            throw ValidationException::withMessages([
                'meter_number' => 'Meter connection changed. Retry the operation.',
            ]);
        }

        return [$meter, $connection];
    }

    /** @return array{MeterReading, Concessionaire, ServiceConnection} */
    private function lockReadingContext(MeterReading $input): array
    {
        $identity = MeterReading::query()->findOrFail($input->id);
        [$meter, $connection] = $this->lockMeterAndConnection($identity->meter_number);
        $reading = MeterReading::query()->lockForUpdate()->findOrFail($input->id);

        if ($reading->meter_number !== $meter->meter_number) {
            throw ValidationException::withMessages([
                'meter_number' => 'Reading meter changed. Retry the operation.',
            ]);
        }

        return [$reading, $meter, $connection];
    }

    /**
     * Convert a nonnegative decimal measurement
     * into integer thousandths.
     */
    private function toMilli(
        mixed $value,
        string $field
    ): int {
        $value = trim((string) $value);

        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/', $value)) {
            throw ValidationException::withMessages([
                $field => 'Enter a nonnegative number with no more than three decimal places.',
            ]);
        }

        $parts = explode('.', $value, 2);

        $whole = (int) $parts[0];

        $fraction = (int) str_pad(
            $parts[1] ?? '',
            3,
            '0'
        );

        return ($whole * 1000) + $fraction;
    }

    /**
     * Convert integer thousandths into decimal string.
     */
    private function fromMilli(int $value): string
    {
        return intdiv($value, 1000)
            .'.'
            .str_pad(
                (string) ($value % 1000),
                3,
                '0',
                STR_PAD_LEFT
            );
    }

    /**
     * Parse and validate a date input.
     */
    private function parseDate(
        mixed $value,
        string $field
    ): Carbon {
        if (
            ! is_string($value)
            || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
        ) {
            throw ValidationException::withMessages([
                $field => 'A valid date in YYYY-MM-DD format is required.',
            ]);
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = false;
        }

        if (
            $date === false
            || $date->format('Y-m-d') !== $value
        ) {
            throw ValidationException::withMessages([
                $field => 'The supplied date is invalid.',
            ]);
        }

        return $date;
    }
}
