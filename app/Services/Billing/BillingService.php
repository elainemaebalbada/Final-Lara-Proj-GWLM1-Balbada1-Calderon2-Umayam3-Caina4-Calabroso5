<?php

namespace App\Services\Billing;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\AuditService;
use App\Services\ClassificationHistoryService;
use App\Services\MeterReadingService;
use App\Services\ProgressiveWaterRateCalculationService;
use App\Services\SystemSettingService;
use App\Services\WaterRateHistoricalRetrievalService;
use App\Support\BillingPeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Regular and evidence-backed catch-up billing. Special readings, uncertain coverage and
 * ownership/replacement/disconnection changes fail closed for later workflows.
 */
final class BillingService
{
    public function __construct(
        private readonly MeterReadingService $readings,
        private readonly ClassificationHistoryService $classifications,
        private readonly WaterRateHistoricalRetrievalService $tariffs,
        private readonly ProgressiveWaterRateCalculationService $calculator,
        private readonly BillCoverageService $coverage,
        private readonly BillNumberService $numbers,
        private readonly SystemSettingService $settings,
        private readonly AuditService $audit,
    ) {}

    /**
     * Read-only individual or batch preview. A fingerprint binds the displayed
     * calculation to the authoritative data, not to a client-supplied amount.
     */
    public function preview(User $actor, string $billingPeriod, ?int $serviceConnectionId = null): array
    {
        $actor = $this->authorizedActor($actor);
        $candidates = $this->readings->getBillableReadings($billingPeriod, $actor, $serviceConnectionId)
            ->keyBy('id');

        $observations = MeterReading::query()
            ->whereDate('billing_period', $billingPeriod)
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->whereHas('concessionaire', function ($query) use ($serviceConnectionId) {
                if ($serviceConnectionId !== null) {
                    $query->where('service_connection_id', $serviceConnectionId);
                }
            })
            ->orderBy('meter_number')->orderBy('id')->get();

        $eligible = [];
        $excluded = [];
        foreach ($observations as $reading) {
            try {
                if (! $candidates->has($reading->id)) {
                    $this->reject('reading', 'Reading is not a submitted, non-abnormal billable observation.');
                }

                $plan = DB::transaction(fn () => $this->prepare($reading->id), 3);
                $eligible[] = [
                    'reading_id' => $reading->id,
                    'meter_number' => $plan['bill']['meter_number'],
                    'billing_period' => $plan['bill']['billing_period'],
                    'bill_type' => $plan['bill']['bill_type'],
                    'covered_periods' => array_column($plan['coverage'], 'billing_period'),
                    'consumption' => $plan['bill']['consumption'],
                    'total_amount' => $plan['bill']['total_amount'],
                    'due_date' => $plan['bill']['due_date'],
                    'owner_name' => $plan['bill']['owner_snapshot']['full_name'],
                    'classification' => $plan['bill']['classification_snapshot']['name'],
                    'fingerprint' => $this->fingerprint($plan),
                ];
            } catch (ValidationException $exception) {
                $excluded[] = [
                    'reading_id' => $reading->id,
                    'meter_number' => $reading->meter_number,
                    'reason' => $exception->validator->errors()->first(),
                ];
            }
        }

        return ['eligible' => $eligible, 'excluded' => $excluded];
    }

    /**
     * Issue one bill atomically. Call once per accepted batch entry.
     * Deliberately do not accept monetary amounts from the request.
     */
    public function generate(
        User $actor,
        int $readingId,
        string $expectedFingerprint,
        ?string $overrideReason = null,
        ?string $ipAddress = null,
    ): Bill {
        return DB::transaction(function () use ($actor, $readingId, $expectedFingerprint, $overrideReason, $ipAddress) {
            $actor = $this->authorizedActor($actor);
            $reason = trim($overrideReason ?? '');
            if ($actor->isAdmin() && (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000)) {
                $this->reject('override_reason', 'Administrator issuance requires a documented reason (5–1000 characters).');
            }

            $plan = $this->prepare($readingId);
            if (! hash_equals($this->fingerprint($plan), $expectedFingerprint)) {
                $this->reject('preview', 'The billing data changed. Preview the reading again before issuing a bill.');
            }

            $issuedAt = CarbonImmutable::now('Asia/Manila');
            if ($issuedAt->toDateString() !== $plan['bill']['presentation_snapshot']['issue_date']) {
                $this->reject('preview', 'The issue date changed. Preview the reading again.');
            }

            $number = $this->numbers->nextForIssue($issuedAt);
            $attributes = $plan['bill'];
            $attributes['presentation_snapshot']['number'] = $number;

            $bill = Bill::create([
                ...$attributes,
                'number' => $number,
                'issue_status' => Bill::STATUS_ISSUED,
                'issued_at' => $issuedAt->utc(),
                'generated_by' => $actor->id,
                'issued_by' => $actor->id,
            ]);

            $bill->rateDetails()->createMany($plan['rates']);
            $bill->readingLinks()->create([
                'meter_reading_id' => $readingId,
                'included_consumption' => $attributes['consumption'],
            ]);
            $bill->periods()->createMany($plan['coverage']);

            // Locked during preparation; no other authorized path can bill it.
            $reading = MeterReading::query()->findOrFail($readingId);
            $reading->update(['status' => ReadingStatus::BILLED]);

            $this->audit->record(
                actor: $actor,
                action: 'BILL_ISSUED',
                entityType: 'bills',
                entityKey: $bill->id,
                description: 'Water bill '.$number.' issued.',
                newValues: [
                    'number' => $number,
                    'meter_number' => $bill->meter_number,
                    'billing_period' => $attributes['billing_period'],
                    'bill_type' => $attributes['bill_type'],
                    'covered_periods' => array_column($plan['coverage'], 'billing_period'),
                    'meter_reading_id' => $readingId,
                    'total_amount' => $bill->total_amount,
                    'due_date' => $attributes['due_date'],
                    'administrator_override' => $actor->isAdmin(),
                ],
                reason: $actor->isAdmin() ? $reason : null,
                ipAddress: $ipAddress,
            );

            return $bill->fresh(['rateDetails', 'readingLinks', 'periods']);
        }, 3);
    }

    private function prepare(int $readingId): array
    {
        $identity = MeterReading::query()->findOrFail($readingId);
        $meterIdentity = Concessionaire::query()->findOrFail($identity->meter_number);
        $connection = ServiceConnection::query()->lockForUpdate()->findOrFail($meterIdentity->service_connection_id);
        $meter = Concessionaire::query()->lockForUpdate()->findOrFail($meterIdentity->meter_number);

        if ((int) $meter->service_connection_id !== (int) $connection->id) {
            $this->reject('reading', 'The meter connection changed. Preview it again.');
        }

        // A regular reading must be on an unchanged first ownership and meter
        // lifecycle. Do not guess previous owners or combine replacement data.
        if ($meter->status !== MeterStatus::ACTIVE
            || $connection->status !== ConnectionStatus::ACTIVE
            || (int) $connection->current_ownership_version !== 1
            || $connection->concessionaires()->count() !== 1
            || $connection->statusHistories()->exists()) {
            $this->reject('reading', 'Connection lifecycle or ownership requires specialized billing review.');
        }

        $reading = MeterReading::query()->findOrFail($readingId);
        if ($reading->meter_number !== $meter->meter_number
            || $reading->reading_type !== ReadingType::REGULAR
            || ! $reading->isBillable()
            || $reading->billing_period === null
            || $reading->previous_reading === null
            || $reading->consumption === null) {
            $this->reject('reading', 'Only a valid submitted regular observation can be issued by this workflow.');
        }

        $period = $reading->billing_period->format('Y-m-d');
        $today = CarbonImmutable::now('Asia/Manila');
        if (! BillingPeriod::isValidDate($period)
            || ! str_ends_with($period, '-01')
            || $period > $today->startOfMonth()->toDateString()
            || $reading->reading_date->format('Y-m-d') > $today->toDateString()
            || $reading->reading_date->format('Y-m-d') < $period) {
            $this->reject('reading', 'The reading date or billing period is not eligible.');
        }

        $start = CarbonImmutable::parse($period, 'Asia/Manila');
        $end = $start->addMonth();
        $installation = CarbonImmutable::parse($meter->installation_date->format('Y-m-d'), 'Asia/Manila');
        if ($installation->greaterThanOrEqualTo($end)
            || $reading->reading_date->format('Y-m-d') <= $installation->toDateString()
            || $connection->connection_date->format('Y-m-d') > $installation->toDateString()) {
            $this->reject('reading', 'The reading does not follow the recorded installation date.');
        }

        // All reading writers acquire the connection lock first. Determine the
        // complete interval before checking its effective issued coverage.
        $reading = MeterReading::query()->lockForUpdate()->findOrFail($readingId);

        if ($reading->status !== ReadingStatus::SUBMITTED || $reading->is_abnormal) {
            $this->reject('reading', 'The reading is no longer eligible.');
        }

        // No special or nonregular lifecycle observations are handled by this
        // first issuance path. A voided observation is not effective evidence.
        if (MeterReading::query()->where('meter_number', $meter->meter_number)
            ->whereNotIn('reading_type', [ReadingType::INITIAL->value, ReadingType::REGULAR->value])
            ->where('status', '!=', ReadingStatus::VOIDED->value)->exists()) {
            $this->reject('reading', 'Special readings require lifecycle billing review.');
        }

        $previous = MeterReading::query()
            ->where('meter_number', $meter->meter_number)
            ->whereKeyNot($readingId)
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->whereDate('reading_date', '<=', $reading->reading_date->format('Y-m-d'))
            ->orderByDesc('reading_date')->orderByDesc('id')->lockForUpdate()->first();

        $firstPeriod = $installation->startOfMonth();
        if ($previous === null) {
            if ($reading->previous_reading_id !== null) {
                $this->reject('reading', 'The recorded preceding observation is missing.');
            }
            $baseline = $meter->initial_reading;
        } else {
            if ((int) $reading->previous_reading_id !== (int) $previous->id
                || $previous->is_abnormal
                || ! in_array($previous->status, [ReadingStatus::SUBMITTED, ReadingStatus::BILLED], true)
                || $previous->reading_date->format('Y-m-d') >= $reading->reading_date->format('Y-m-d')) {
                $this->reject('reading', 'The preceding observation is invalid or unresolved.');
            }

            if ($previous->reading_type === ReadingType::REGULAR) {
                $previousPeriod = $previous->billing_period?->format('Y-m-d');
                if ($previousPeriod === null || ! BillingPeriod::isValidDate($previousPeriod)
                    || ! str_ends_with($previousPeriod, '-01')
                    || $previousPeriod < $firstPeriod->toDateString()
                    || $previousPeriod >= $period
                    || $previous->reading_date->format('Y-m-d') < $previousPeriod
                    || $previous->reading_date->format('Y-m-d') <= $installation->toDateString()) {
                    $this->reject('reading', 'The preceding regular billing period is invalid.');
                }
                $firstPeriod = CarbonImmutable::parse($previousPeriod, 'Asia/Manila')->addMonth();
            } elseif ($previous->reading_type !== ReadingType::INITIAL
                || $previous->reading_date->format('Y-m-01') !== $installation->format('Y-m-01')
                || $previous->reading_date->format('Y-m-d') < $installation->toDateString()
                || BigDecimal::of($previous->current_reading)->compareTo($meter->initial_reading) !== 0) {
                $this->reject('reading', 'The initial baseline requires specialized review.');
            }

            $baseline = $previous->current_reading;
        }

        // Missing periods must actually be missing, not draft/flagged records
        // or intervening observations recorded out of calendar order.
        if (MeterReading::query()->where('meter_number', $meter->meter_number)
            ->whereKeyNot($readingId)
            ->where('reading_type', ReadingType::REGULAR->value)
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->where(function ($query) use ($firstPeriod, $period, $reading) {
                $query->where(function ($covered) use ($firstPeriod, $period) {
                    $covered->whereDate('billing_period', '>=', $firstPeriod->toDateString())
                        ->whereDate('billing_period', '<=', $period);
                })->orWhere(function ($outOfOrder) use ($period, $reading) {
                    $outOfOrder->whereDate('billing_period', '<=', $period)
                        ->whereDate('reading_date', '>=', $reading->reading_date->format('Y-m-d'));
                })->orWhereNull('billing_period');
            })->exists()) {
            $this->reject('reading', 'Another unresolved or out-of-order regular observation affects the selected coverage.');
        }

        $coverageStart = $installation->greaterThan($firstPeriod) ? $installation : $firstPeriod;
        $this->coverage->assertAvailable($connection->id, $coverageStart, $end, [$readingId]);

        if (BigDecimal::of($reading->previous_reading)->compareTo($baseline) !== 0
            || BigDecimal::of($reading->current_reading)->minus($baseline)->compareTo($reading->consumption) !== 0
            || BigDecimal::of($reading->consumption)->compareTo('0') < 0) {
            $this->reject('reading', 'Stored consumption does not match the actual preceding and current readings.');
        }

        // Establish each actual covered month. No fictional meter readings or
        // per-month distribution of the measured cumulative consumption.
        $coverage = [];
        $classification = null;
        for ($cursor = $firstPeriod; $cursor->lessThanOrEqualTo($start); $cursor = $cursor->addMonth()) {
            $month = $cursor->toDateString();
            $resolved = $this->classifications->resolveForPeriod($meter->meter_number, $month);
            if ($classification !== null && (int) $classification->id !== (int) $resolved->id) {
                $this->reject('classification', 'Classification changed during catch-up coverage; manual review is required.');
            }
            $classification = $resolved;

            $segmentStart = $installation->greaterThan($cursor) ? $installation : $cursor;
            $coverage[] = [
                'service_connection_id' => $connection->id,
                'billing_period' => $month,
                'coverage_type' => $segmentStart->equalTo($cursor) ? 'FULL_PERIOD' : 'PARTIAL_SEGMENT',
                // Canonical UTC strings keep fingerprint and comparisons stable.
                'coverage_start' => $segmentStart->utc()->format('Y-m-d H:i:s'),
                'coverage_end' => $cursor->addMonth()->utc()->format('Y-m-d H:i:s'),
            ];
        }

        $eligiblePeriods = count($coverage);
        $billType = $eligiblePeriods > 1 ? 'CATCH_UP' : 'REGULAR';

        // Match activation lock order; check every month under the same
        // classification lock, including scheduled but not yet activated tariffs.
        $classification = ConcessionaireClassification::query()->lockForUpdate()->findOrFail($classification->id);
        $tariff = null;
        foreach ($coverage as $segment) {
            $month = $segment['billing_period'];
            if (WaterRate::query()->where('classification_id', $classification->id)
                ->where('status', WaterRate::STATUS_SCHEDULED)
                ->whereDate('effective_from', '<=', $month)
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>', $month))
                ->exists()) {
                $this->reject('tariff', 'A scheduled tariff awaiting activation affects this period.');
            }
            $resolved = $this->tariffs->resolveForBillingPeriod($classification->id, $month);
            if ($tariff !== null && (int) $tariff->id !== (int) $resolved->id) {
                $this->reject('tariff', 'Tariff version changed during catch-up coverage; manual review is required.');
            }
            $tariff = $resolved;
        }
        $tiers = $tariff->tiers->map(fn ($tier) => $tier->only(['id', 'tier_order', 'lower_bound', 'upper_bound', 'rate_per_m3']))->all();

        try {
            $calculation = $this->calculator->calculate($reading->consumption, $tiers, $eligiblePeriods);
        } catch (InvalidArgumentException $exception) {
            $this->reject('tariff', $exception->getMessage());
        }
        // Expanded tier bounds are persisted in NUMERIC(14,3). Reject before
        // issuance rather than let the database truncate or overflow.
        foreach ($calculation['breakdown'] as $detail) {
            foreach (['lower_bound', 'upper_bound'] as $bound) {
                if ($detail[$bound] !== null && BigDecimal::of($detail[$bound])->compareTo('99999999999.999') > 0) {
                    $this->reject('tariff', 'Expanded catch-up tier bounds exceed supported precision.');
                }
            }
        }

        $byOrder = $tariff->tiers->keyBy('tier_order');
        $rates = array_map(fn (array $detail) => [
            'tier_id' => $byOrder[$detail['tier_order']]->id,
            'tier_order' => $detail['tier_order'],
            'lower_bound' => $detail['lower_bound'],
            'upper_bound' => $detail['upper_bound'],
            'quantity' => $detail['quantity'],
            'rate' => $detail['rate_per_m3'],
            'unrounded_charge' => $detail['charge'],
            'display_charge' => (string) BigDecimal::of($detail['charge'])->toScale(2, RoundingMode::HALF_UP),
        ], $calculation['breakdown']);

        // Preserve the allowance used at issue time, not a recalculated due date.
        SystemSetting::query()->where('setting_key', 'payment_allowance_days')->lockForUpdate()->firstOrFail();
        $allowance = $this->settings->paymentAllowanceDays();
        $dueDate = $today->addDays($allowance)->toDateString();

        $owner = [
            'full_name' => $meter->full_name,
            'first_name' => $meter->first_name,
            'middle_name' => $meter->middle_name,
            'last_name' => $meter->last_name,
            'establishment_name' => $meter->establishment_name,
            'ownership_version' => (int) $connection->current_ownership_version,
        ];
        $address = [
            'connection_number' => $connection->connection_number,
            'service_address' => $connection->service_address,
            'barangay' => $connection->barangay,
        ];
        $class = $classification->only(['id', 'code', 'name']);
        $tariffSnapshot = [
            'id' => $tariff->id,
            'name' => $tariff->name,
            'version' => $tariff->version,
            'effective_from' => $tariff->effective_from->format('Y-m-d'),
            'effective_until' => $tariff->effective_until?->format('Y-m-d'),
            'tiers' => $tiers,
        ];
        $readingEvidence = [[
            'meter_reading_id' => $readingId,
            'meter_number' => $meter->meter_number,
            'previous_reading_id' => $reading->previous_reading_id,
            'reading_date' => $reading->reading_date->format('Y-m-d'),
            'previous_reading' => $reading->previous_reading,
            'current_reading' => $reading->current_reading,
            'consumption' => $reading->consumption,
        ]];

        $replacedBillId = Bill::query()->where('service_connection_id', $connection->id)
            ->where('ownership_version', $connection->current_ownership_version)
            ->where('issue_status', Bill::STATUS_CANCELLED)
            ->whereHas('readingLinks', fn ($query) => $query->where('meter_reading_id', $readingId))
            ->orderByDesc('id')->value('id');

        return [
            'bill' => [
                'service_connection_id' => $connection->id,
                'meter_number' => $meter->meter_number,
                'classification_id' => $classification->id,
                'water_rate_id' => $tariff->id,
                'ownership_version' => 1,
                'billing_period' => $period,
                'bill_type' => $billType,
                'replaces_bill_id' => $replacedBillId,
                'owner_snapshot' => $owner,
                'address_snapshot' => $address,
                'classification_snapshot' => $class,
                'tariff_snapshot' => $tariffSnapshot,
                'reading_breakdown' => $readingEvidence,
                'presentation_snapshot' => [
                    'owner' => $owner,
                    'address' => $address,
                    'classification' => $class,
                    'tariff' => $tariffSnapshot,
                    'readings' => $readingEvidence,
                    'rates' => $rates,
                    'issue_date' => $today->toDateString(),
                    'billing_period' => $period,
                    'bill_type' => $billType,
                    'covered_periods' => array_column($coverage, 'billing_period'),
                    'due_date' => $dueDate,
                    'payment_allowance_days' => $allowance,
                    'total_amount' => $calculation['total'],
                    'rounding_adjustment' => $calculation['rounding_adjustment'],
                ],
                'consumption' => $calculation['consumption'],
                'unrounded_amount' => $calculation['total_before_rounding'],
                'rounding_adjustment' => $calculation['rounding_adjustment'],
                'total_amount' => $calculation['total'],
                'due_date' => $dueDate,
            ],
            'rates' => $rates,
            'coverage' => $coverage,
        ];
    }

    private function authorizedActor(User $actor): User
    {
        abort_unless($actor->exists, 403);
        $actor = User::query()->findOrFail($actor->id);
        abort_unless($actor->isActive() && ! $actor->requiresPasswordChange()
            && ($actor->isAdmin() || $actor->isTreasurer()), 403);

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
