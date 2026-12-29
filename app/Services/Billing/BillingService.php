<?php

namespace App\Services\Billing;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ConnectionStatusHistory;
use App\Models\OwnershipHistory;
use App\Models\BillMeterReading;
use App\Models\MeterReading;
use App\Models\MeterReplacement;
use App\Models\BillPeriod;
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
 * Regular, catch-up and evidence-backed lifecycle final billing.
 * Ambiguous or unsupported observation intervals fail closed.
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
            foreach ($attributes['reading_breakdown'] as $evidence) {
                $bill->readingLinks()->create([
                    'meter_reading_id' => $evidence['meter_reading_id'],
                    'included_consumption' => $evidence['consumption'],
                ]);
                // Every charge-bearing observation was locked and validated in prepare().
                MeterReading::query()->findOrFail($evidence['meter_reading_id'])
                    ->update(['status' => ReadingStatus::BILLED]);
            }
            $bill->periods()->createMany($plan['coverage']);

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
                    'meter_reading_ids' => array_column($attributes['reading_breakdown'], 'meter_reading_id'),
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

        $reading = MeterReading::query()->lockForUpdate()->findOrFail($readingId);
        if (in_array($reading->reading_type, [ReadingType::DISCONNECTION_FINAL, ReadingType::CLOSURE_FINAL, ReadingType::OWNERSHIP_TRANSFER], true)) {
            return $this->prepareFinal($connection, $meter, $reading);
        }

        if ($reading->reading_type === ReadingType::REGULAR
            && $meter->status === MeterStatus::ACTIVE && $connection->status === ConnectionStatus::ACTIVE
            && ((int) $connection->current_ownership_version !== 1
                || $connection->concessionaires()->count() !== 1 || $connection->statusHistories()->exists())) {
            return $this->prepareLifecycleRegular($connection, $meter, $reading);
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

        $billType = count($coverage) > 1 ? 'CATCH_UP' : 'REGULAR';

        return $this->buildPlan($connection, $meter, $reading, [$reading], $coverage, $classification, $billType);
    }

    /**
     * Bill only final observations with explicit A2/A4 lifecycle evidence.
     * Phase B1 handles a single unambiguous current-month interval on a
     * single-meter, first-ownership connection. Other cases remain blocked.
     */
    private function prepareFinal(ServiceConnection $connection, Concessionaire $meter, MeterReading $reading): array
    {
        if ($connection->current_ownership_version !== 1 || $connection->concessionaires()->count() !== 1) {
            $this->reject('reading', 'Final reading spans a replacement or later ownership; specialized billing is required.');
        }
        if (! $reading->isBillable() || $reading->billing_period === null || $reading->consumption === null
            || $reading->previous_reading === null || ! $reading->verified_by || ! $reading->verified_at) {
            $this->reject('reading', 'A verified submitted final reading with measured consumption is required.');
        }
        $date = $reading->reading_date->format('Y-m-d');
        $period = $reading->billing_period->format('Y-m-d');
        $today = CarbonImmutable::now('Asia/Manila');
        $start = CarbonImmutable::parse($period, 'Asia/Manila');
        $end = CarbonImmutable::parse($date, 'Asia/Manila');
        $installation = CarbonImmutable::parse($meter->installation_date->format('Y-m-d'), 'Asia/Manila');
        if (! BillingPeriod::isValidDate($period) || $period !== $end->format('Y-m-01')
            || $end->greaterThan($today->startOfDay()) || $end->lessThanOrEqualTo($installation)
            || $connection->connection_date->format('Y-m-d') > $installation->toDateString()) {
            $this->reject('reading', 'The final observation date and billing period are inconsistent.');
        }

        $history = null;
        $billType = 'FINAL';
        if ($reading->reading_type === ReadingType::OWNERSHIP_TRANSFER) {
            $history = OwnershipHistory::query()->where('final_reading_id', $reading->id)->lockForUpdate()->first();
            if (! $history || $history->status !== OwnershipHistory::PENDING
                || (int) $history->service_connection_id !== (int) $connection->id
                || $history->meter_number !== $meter->meter_number
                || $history->previous_ownership_version !== $connection->current_ownership_version
                || $history->previous_owner != $meter->only(['first_name', 'middle_name', 'last_name', 'establishment_name', 'contact_number'])
                || $connection->status !== ConnectionStatus::ACTIVE || $meter->status !== MeterStatus::ACTIVE) {
                $this->reject('ownership', 'The pending transfer does not match the current previous owner and final reading.');
            }
            $billType = 'OWNERSHIP_SEGMENT';
        } else {
            $history = ConnectionStatusHistory::query()->where('final_reading_id', $reading->id)->lockForUpdate()->first();
            $expected = $reading->reading_type === ReadingType::DISCONNECTION_FINAL ? 'DISCONNECTED' : 'INACTIVE';
            if (! $history || (int) $history->service_connection_id !== (int) $connection->id
                || $history->meter_number !== $meter->meter_number || $history->new_status !== $expected
                || $history->effective_at->copy()->setTimezone('Asia/Manila')->toDateString() !== $date
                || ! in_array($history->previous_status, $expected === 'DISCONNECTED' ? ['ACTIVE'] : ['ACTIVE', 'DISCONNECTED'], true)) {
                $this->reject('reading', 'Final reading has no matching authorized connection status history.');
            }
        }

        // Read the actual chain before this endpoint under the connection lock.
        // Never silently allocate missing consumption to an invented month.
        $observations = MeterReading::query()->where('meter_number', $meter->meter_number)
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->whereDate('reading_date', '<=', $date)
            ->orderBy('reading_date')->orderBy('id')->lockForUpdate()->get();
        if ((int) $observations->last()?->id !== (int) $reading->id) {
            $this->reject('reading', 'Conflicting observations share this final observation date.');
        }
        $chain = [$reading];
        $cursor = $reading;
        $previous = null;
        for ($index = $observations->count() - 2; $index >= 0; $index--) {
            $candidate = $observations[$index];
            if ((int) $cursor->previous_reading_id !== (int) $candidate->id
                || $candidate->reading_date->format('Y-m-d') >= $cursor->reading_date->format('Y-m-d')
                || $candidate->is_abnormal
                || ! in_array($candidate->status, [ReadingStatus::SUBMITTED, ReadingStatus::BILLED], true)) {
                $this->reject('reading', 'The actual final reading chain is incomplete or unresolved.');
            }
            if ($candidate->reading_type === ReadingType::REGULAR && $candidate->status === ReadingStatus::SUBMITTED
                && $candidate->billing_period?->format('Y-m-d') === $period
                && $candidate->reading_date->format('Y-m') === $start->format('Y-m')) {
                array_unshift($chain, $candidate);
                $cursor = $candidate;
                continue;
            }
            $previous = $candidate;
            break;
        }

        if ($reading->reading_type === ReadingType::CLOSURE_FINAL && $history->previous_status === 'DISCONNECTED'
            && (! $previous || $previous->reading_type !== ReadingType::DISCONNECTION_FINAL
                || count($chain) !== 1 || ! BigDecimal::of($reading->consumption)->isZero())) {
            $this->reject('reading', 'A disconnected closure must follow valid disconnection evidence without unaccounted movement.');
        }

        $coverageStart = $start;
        if ($previous === null) {
            if ($cursor->previous_reading_id !== null || $installation->format('Y-m') !== $start->format('Y-m')) {
                $this->reject('reading', 'Unresolved earlier billing months require catch-up review.');
            }
            $baseline = $meter->initial_reading;
            $coverageStart = $installation;
        } else {
            $baseline = $previous->current_reading;
            $previousDate = CarbonImmutable::parse($previous->reading_date->format('Y-m-d'), 'Asia/Manila');
            if ($previous->reading_type === ReadingType::INITIAL) {
                if ($installation->format('Y-m') !== $start->format('Y-m')
                    || $previousDate->lessThan($installation) || $previousDate->format('Y-m') !== $start->format('Y-m')
                    || BigDecimal::of($baseline)->compareTo($meter->initial_reading) !== 0) {
                    $this->reject('reading', 'The initial baseline or earlier months require review.');
                }
                $coverageStart = $installation;
            } elseif ($previous->reading_type === ReadingType::REGULAR && $previous->status === ReadingStatus::BILLED
                && $previous->billing_period?->format('Y-m-d') === $start->subMonth()->toDateString()) {
                if (! $this->hasEffectiveCharge($connection, $previous)) {
                    $this->reject('reading', 'The prior billed observation has no effective bill evidence.');
                }
                if ($previousDate->greaterThan($coverageStart)) {
                    $coverageStart = $previousDate;
                }
            } elseif ($reading->reading_type === ReadingType::CLOSURE_FINAL && $history->previous_status === 'DISCONNECTED'
                && $previous->reading_type === ReadingType::DISCONNECTION_FINAL && $previous->status === ReadingStatus::BILLED
                && count($chain) === 1 && BigDecimal::of($reading->consumption)->isZero()
                && $this->hasEffectiveCharge($connection, $previous)) {
                if ($previousDate->greaterThan($coverageStart)) {
                    $coverageStart = $previousDate;
                }
            } else {
                $this->reject('reading', 'An earlier billed segment, reconnection, or unresolved period requires specialized billing review.');
            }
        }
        if ($end->lessThanOrEqualTo($coverageStart)) {
            $this->reject('coverage', 'The date-only final observation does not define a positive current-month coverage interval.');
        }
        foreach ($chain as $item) {
            if ($item->previous_reading === null || $item->consumption === null
                || BigDecimal::of($item->previous_reading)->compareTo($baseline) !== 0
                || BigDecimal::of($item->consumption)->isNegative()
                || BigDecimal::of($item->current_reading)->minus($baseline)->compareTo($item->consumption) !== 0) {
                $this->reject('reading', 'Stored consumption does not match the final observation chain.');
            }
            $baseline = $item->current_reading;
        }

        // Other submitted or draft charge-bearing observations before this
        // endpoint may not be skipped. Verify earlier billed evidence as well.
        $selected = array_map(fn ($item) => $item->id, $chain);
        foreach ($observations as $item) {
            if (! $item->reading_type->isBillable() || in_array($item->id, $selected, true)) {
                continue;
            }
            if ($item->status !== ReadingStatus::BILLED || ! $this->hasEffectiveCharge($connection, $item)) {
                $this->reject('reading', 'Resolve earlier observation and bill evidence before final billing.');
            }
        }
        $this->coverage->assertAvailable($connection->id, $coverageStart, $end, $selected);
        $coverage = [[
            'service_connection_id' => $connection->id, 'billing_period' => $period,
            'coverage_type' => 'PARTIAL_SEGMENT',
            'coverage_start' => $coverageStart->utc()->format('Y-m-d H:i:s'),
            'coverage_end' => $end->utc()->format('Y-m-d H:i:s'),
        ]];
        $classification = $this->classifications->resolveForPeriod($meter->meter_number, $period);

        return $this->buildPlan($connection, $meter, $reading, $chain, $coverage, $classification, $billType);
    }

    /**
     * A single verified lifecycle transition, with contiguous subsequent
     * monthly observations. Never infer consumption across missing periods.
     */
    private function prepareLifecycleRegular(ServiceConnection $connection, Concessionaire $meter, MeterReading $reading): array
    {
        $period = $reading->billing_period?->format('Y-m-d');
        $date = $reading->reading_date->format('Y-m-d');
        if (! $period || ! BillingPeriod::isValidDate($period) || $period !== $reading->reading_date->format('Y-m-01')
            || $date > CarbonImmutable::now('Asia/Manila')->toDateString() || ! $reading->isBillable()) {
            $this->reject('reading', 'A submitted regular observation in its actual billing month is required.');
        }
        $start = CarbonImmutable::parse($period, 'Asia/Manila');
        $end = $start->addMonth();
        $version = (int) $connection->current_ownership_version;
        $statuses = $connection->statusHistories()->reorder('id')->lockForUpdate()->get();
        $transfers = OwnershipHistory::query()->where('service_connection_id', $connection->id)->lockForUpdate()->get();
        $replacements = MeterReplacement::query()->where('service_connection_id', $connection->id)->lockForUpdate()->get();
        $observations = MeterReading::query()
            ->whereHas('concessionaire', fn ($q) => $q->where('service_connection_id', $connection->id))
            ->where('status', '!=', ReadingStatus::VOIDED->value)
            ->orderBy('reading_date')->orderBy('id')->lockForUpdate()->get();
        $current = $observations->whereStrict('meter_number', $meter->meter_number)->values();
        $older = $current->filter(fn ($item) => $item->reading_date->format('Y-m-d') <= $date)->values();
        $previous = $older->count() >= 2 ? $older[$older->count() - 2] : null;
        if ((int) $older->last()?->id !== (int) $reading->id || ! $previous
            || (int) $reading->previous_reading_id !== (int) $previous->id
            || $previous->reading_date->format('Y-m-d') >= $date || $previous->is_abnormal
            || ! in_array($previous->status, [ReadingStatus::SUBMITTED, ReadingStatus::BILLED], true)) {
            $this->reject('reading', 'The lifecycle or ownership observation chain is incomplete.');
        }
        $this->assertMeasuredSegment($reading, $previous->current_reading);
        $chain = [$reading];
        $coverageStart = $start;
        $classification = $this->classifications->resolveForPeriod($meter->meter_number, $period);
        $anchor = null;
        $priorOwner = null;

        if ($version === 1 && $replacements->count() === 1 && $statuses->isEmpty() && $transfers->isEmpty()
            && $connection->concessionaires()->count() === 2) {
            $replacement = $replacements->first();
            $old = Concessionaire::query()->lockForUpdate()->findOrFail($replacement->old_meter_number);
            $final = $observations->firstWhere('id', $replacement->final_reading_id);
            $anchor = $observations->firstWhere('id', $replacement->baseline_reading_id);
            $transition = $replacement->replacement_date->format('Y-m-d');
            if ($replacement->new_meter_number !== $meter->meter_number || $old->status !== MeterStatus::REPLACED
                || (int) $old->service_connection_id !== (int) $connection->id
                || ! $anchor || ! $final || $anchor->meter_number !== $meter->meter_number
                || $final->meter_number !== $old->meter_number || $anchor->reading_type !== ReadingType::INITIAL
                || $anchor->status !== ReadingStatus::SUBMITTED || $anchor->is_abnormal
                || $final->reading_type !== ReadingType::REPLACEMENT_FINAL || $final->is_abnormal
                || ! $final->verified_at || ! $final->verified_by
                || $anchor->reading_date->format('Y-m-d') !== $transition
                || $final->reading_date->format('Y-m-d') !== $transition
                || BigDecimal::of($anchor->current_reading)->compareTo($replacement->new_initial_reading) !== 0
                || BigDecimal::of($anchor->current_reading)->compareTo($meter->initial_reading) !== 0
                || BigDecimal::of($final->current_reading)->compareTo($replacement->old_final_reading) !== 0) {
                $this->reject('reading', 'Replacement final and baseline evidence is inconsistent.');
            }
            if ((int) $previous->id === (int) $anchor->id) {
                if ($period !== $anchor->reading_date->format('Y-m-01') || $final->status !== ReadingStatus::SUBMITTED
                    || $final->billing_period?->format('Y-m-d') !== $period
                    || $this->classifications->resolveForPeriod($old->meter_number, $period)->id !== $classification->id) {
                    $this->reject('reading', 'Cross-month or previously resolved replacement requires specialized review.');
                }
                $oldItems = $observations->whereStrict('meter_number', $old->meter_number)->values();
                if ((int) $oldItems->last()?->id !== (int) $final->id) {
                    $this->reject('reading', 'The old meter has inconsistent final observations.');
                }
                $oldChain = [$final];
                $cursor = $final;
                $baseline = $old->initial_reading;
                $installation = CarbonImmutable::parse($old->installation_date->format('Y-m-d'), 'Asia/Manila');
                $coverageStart = $installation->greaterThan($start) ? $installation : $start;
                for ($i = $oldItems->count() - 2; $i >= 0; $i--) {
                    $item = $oldItems[$i];
                    if ((int) $cursor->previous_reading_id !== (int) $item->id || $item->is_abnormal
                        || $item->reading_date->format('Y-m-d') >= $cursor->reading_date->format('Y-m-d')) {
                        $this->reject('reading', 'Old meter observation chain is incomplete.');
                    }
                    $baseline = $item->current_reading;
                    if ($item->reading_type === ReadingType::REGULAR && $item->status === ReadingStatus::SUBMITTED
                        && $item->billing_period?->format('Y-m-d') === $period && $item->reading_date->format('Y-m-01') === $period) {
                        array_unshift($oldChain, $item);
                        $cursor = $item;
                        $baseline = $old->initial_reading;
                        continue;
                    }
                    if ($item->reading_type === ReadingType::INITIAL && $item->status === ReadingStatus::SUBMITTED
                        && $installation->format('Y-m-01') === $period && BigDecimal::of($baseline)->compareTo($old->initial_reading) === 0) {
                        break;
                    }
                    if ($item->reading_type === ReadingType::REGULAR && $item->status === ReadingStatus::BILLED
                        && $item->billing_period?->format('Y-m-d') === $start->subMonth()->toDateString()
                        && $this->hasEffectiveCharge($connection, $item)) {
                        break;
                    }
                    $this->reject('reading', 'Earlier old-meter periods must be resolved first.');
                }
                if (($cursor->previous_reading_id === null && $installation->format('Y-m-01') !== $period)
                    || ($cursor->previous_reading_id !== null && $oldItems->firstWhere('id', $cursor->previous_reading_id) === null)) {
                    $this->reject('reading', 'Missing old-meter periods require review before replacement billing.');
                }
                foreach ($oldChain as $item) {
                    $this->assertMeasuredSegment($item, $baseline);
                    $baseline = $item->current_reading;
                }
                $chain = [...$oldChain, $reading];
            } elseif ($final->status !== ReadingStatus::BILLED || ! $this->hasEffectiveCharge($connection, $final)) {
                $this->reject('reading', 'The previous meter final reading has not been effectively billed.');
            }
        } elseif ($version === 1 && $statuses->count() === 2 && $replacements->isEmpty() && $transfers->isEmpty()
            && $connection->concessionaires()->count() === 1) {
            [$disconnect, $reconnect] = $statuses->all();
            $anchor = $observations->firstWhere('id', $reconnect->baseline_reading_id);
            $final = $observations->firstWhere('id', $disconnect->final_reading_id);
            if ($disconnect->previous_status !== 'ACTIVE' || $disconnect->new_status !== 'DISCONNECTED'
                || $reconnect->previous_status !== 'DISCONNECTED' || $reconnect->new_status !== 'ACTIVE'
                || ! $anchor || ! $final || $anchor->reading_type !== ReadingType::RECONNECTION
                || $anchor->status !== ReadingStatus::SUBMITTED || $anchor->is_abnormal
                || $final->reading_type !== ReadingType::DISCONNECTION_FINAL || $final->status !== ReadingStatus::BILLED
                || ! $this->hasEffectiveCharge($connection, $final)
                || $anchor->meter_number !== $meter->meter_number || $final->meter_number !== $meter->meter_number
                || $disconnect->meter_number !== $meter->meter_number || $reconnect->meter_number !== $meter->meter_number
                || (int) $anchor->previous_reading_id !== (int) $final->id
                || $anchor->reading_date->format('Y-m-d') <= $final->reading_date->format('Y-m-d')
                || $reconnect->effective_at->copy()->setTimezone('Asia/Manila')->toDateString() !== $anchor->reading_date->format('Y-m-d')
                || BigDecimal::of($anchor->current_reading)->compareTo($final->current_reading) !== 0) {
                $this->reject('reading', 'Reconnection requires linked, effectively billed disconnection and unchanged baseline evidence.');
            }
            if ((int) $previous->id === (int) $anchor->id) {
                $coverageStart = CarbonImmutable::parse($anchor->reading_date->format('Y-m-d'), 'Asia/Manila');
            }
        } elseif ($version === 2 && $transfers->count() === 1 && $replacements->isEmpty() && $statuses->isEmpty()
            && $connection->concessionaires()->count() === 1) {
            $transfer = $transfers->first();
            $anchor = $observations->firstWhere('id', $transfer->final_reading_id);
            if ($transfer->status !== OwnershipHistory::COMPLETED || $transfer->previous_ownership_version !== 1
                || $transfer->new_ownership_version !== $version || $transfer->meter_number !== $meter->meter_number
                || ! $transfer->effective_date || ! $transfer->completed_at
                || $transfer->new_owner != $meter->only(['first_name', 'middle_name', 'last_name', 'establishment_name', 'contact_number'])
                || ! $anchor || $anchor->meter_number !== $meter->meter_number || $anchor->reading_type !== ReadingType::OWNERSHIP_TRANSFER
                || $anchor->status !== ReadingStatus::BILLED || $anchor->is_abnormal
                || ! $this->hasEffectiveCharge($connection, $anchor, 1)) {
                $this->reject('ownership', 'Completed ownership and effective previous-owner final billing evidence are required.');
            }
            $priorOwner = $anchor->reading_date->format('Y-m-d');
            if ((int) $previous->id === (int) $anchor->id) {
                $coverageStart = CarbonImmutable::parse($transfer->effective_date->format('Y-m-d'), 'Asia/Manila');
            }
        } else {
            $this->reject('reading', 'Multiple or unsupported lifecycle or ownership transitions require specialized review.');
        }

        if (($statuses->isNotEmpty() || $transfers->isNotEmpty())
            && (int) $reading->regular_segment_id !== (int) $anchor->id) {
            $this->reject('reading', 'The regular observation is not assigned to the authorized lifecycle segment.');
        }
        if ((int) $previous->id === (int) $anchor->id) {
            if ($coverageStart->format('Y-m-01') !== $period || $coverageStart->toDateString() >= $date) {
                $this->reject('reading', 'First post-transition billing requires a proven current-month observation interval.');
            }
        } elseif ($previous->reading_type !== ReadingType::REGULAR || $previous->status !== ReadingStatus::BILLED
            || $previous->billing_period?->format('Y-m-d') !== $start->subMonth()->toDateString()
            || $previous->reading_date->format('Y-m-d') <= $anchor->reading_date->format('Y-m-d')
            || ! $this->hasEffectiveCharge($connection, $previous)) {
            $this->reject('reading', 'Resolve earlier or missed periods before billing after a lifecycle transition.');
        }

        $selected = array_map(fn ($item) => $item->id, $chain);
        foreach ($observations as $item) {
            if (! $item->reading_type->isBillable() || in_array($item->id, $selected, true)) {
                continue;
            }
            // Do not ignore other observations for this month, including those
            // recorded out of order. Future genuine months are not charged here.
            if ($item->reading_date->format('Y-m-d') > $date
                && $item->billing_period?->format('Y-m-d') > $period) {
                continue;
            }
            $ownerVersion = $priorOwner !== null && $item->reading_date->format('Y-m-d') <= $priorOwner ? 1 : $version;
            if ($item->status !== ReadingStatus::BILLED || ! $this->hasEffectiveCharge($connection, $item, $ownerVersion)) {
                $this->reject('reading', 'Other charge-bearing observations must be resolved before this bill.');
            }
        }
        $this->coverage->assertAvailable($connection->id, $coverageStart, $end, $selected);
        $coverage = [[
            'service_connection_id' => $connection->id, 'billing_period' => $period,
            'coverage_type' => $coverageStart->equalTo($start) ? 'FULL_PERIOD' : 'PARTIAL_SEGMENT',
            'coverage_start' => $coverageStart->utc()->format('Y-m-d H:i:s'),
            'coverage_end' => $end->utc()->format('Y-m-d H:i:s'),
        ]];

        return $this->buildPlan($connection, $meter, $reading, $chain, $coverage, $classification, 'REGULAR', true);
    }

    private function assertMeasuredSegment(MeterReading $reading, string $baseline): void
    {
        if (! $reading->reading_type->isBillable() || ! $reading->isBillable()
            || $reading->previous_reading === null || $reading->consumption === null
            || BigDecimal::of($reading->previous_reading)->compareTo($baseline) !== 0
            || BigDecimal::of($reading->current_reading)->minus($baseline)->compareTo($reading->consumption) !== 0
            || BigDecimal::of($reading->consumption)->isNegative()) {
            $this->reject('reading', 'Stored consumption does not match the measured lifecycle segment.');
        }
    }

    private function hasEffectiveCharge(ServiceConnection $connection, MeterReading $reading, ?int $ownershipVersion = null): bool
    {
        $links = BillMeterReading::query()->where('meter_reading_id', $reading->id)
            ->whereHas('bill', fn ($query) => $query->where('service_connection_id', $connection->id)
                ->where('ownership_version', $ownershipVersion ?? $connection->current_ownership_version)
                ->where('issue_status', Bill::STATUS_ISSUED)->where('issued_at', '<=', CarbonImmutable::now('UTC')))
            ->get();
        return $links->count() === 1 && $reading->consumption !== null
            && BigDecimal::of($links->first()->included_consumption)->compareTo($reading->consumption) === 0;
    }

    private function buildPlan(ServiceConnection $connection, Concessionaire $meter, MeterReading $reading,
        array $chargedReadings, array $coverage, ConcessionaireClassification $classification, string $billType, bool $continueMonthlyTiers = false): array
    {
        $readingId = $reading->id;
        $period = $reading->billing_period->format('Y-m-d');
        $today = CarbonImmutable::now('Asia/Manila');
        $eligiblePeriods = count($coverage);
        $consumption = BigDecimal::zero()->toScale(3);
        foreach ($chargedReadings as $charged) {
            $consumption = $consumption->plus($charged->consumption);
        }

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

        $previousConsumption = BigDecimal::zero()->toScale(3);
        $previousBills = [];
        if ($continueMonthlyTiers) {
            // The tier allowance belongs to the connection/month, not the meter
            // or owner. Only single-month, matching effective segments qualify.
            $segments = BillPeriod::query()->where('service_connection_id', $connection->id)
                ->whereDate('billing_period', $period)->whereHas('bill', fn ($q) => $q->where('issue_status', Bill::STATUS_ISSUED))
                ->with('bill')->orderBy('coverage_start')->get();
            foreach ($segments as $segment) {
                $prior = $segment->bill;
                if ($prior->periods()->count() !== 1 || $prior->billing_period->format('Y-m-d') !== $period
                    || (int) $prior->classification_id !== (int) $classification->id
                    || (int) $prior->water_rate_id !== (int) $tariff->id
                    || $segment->coverage_end->greaterThan(CarbonImmutable::parse($coverage[0]['coverage_start'], 'UTC'))
                    || $prior->issued_at->greaterThan(CarbonImmutable::now('UTC'))) {
                    $this->reject('tariff', 'Prior monthly coverage or tariff evidence requires specialized review.');
                }
                $previousConsumption = $previousConsumption->plus($prior->consumption);
                $previousBills[] = $prior->id;
            }
        }
        try {
            $calculation = $this->calculator->calculate((string) $consumption, $tiers, $eligiblePeriods, (string) $previousConsumption);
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
            'previously_consumed' => (string) $previousConsumption,
            'preceding_bill_ids' => $previousBills,
        ];
        $readingEvidence = array_map(fn (MeterReading $charged) => [
            'meter_reading_id' => $charged->id,
            'meter_number' => $charged->meter_number,
            'previous_reading_id' => $charged->previous_reading_id,
            'reading_date' => $charged->reading_date->format('Y-m-d'),
            'previous_reading' => $charged->previous_reading,
            'current_reading' => $charged->current_reading,
            'consumption' => $charged->consumption,
        ], $chargedReadings);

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
                'ownership_version' => (int) $connection->current_ownership_version,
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
