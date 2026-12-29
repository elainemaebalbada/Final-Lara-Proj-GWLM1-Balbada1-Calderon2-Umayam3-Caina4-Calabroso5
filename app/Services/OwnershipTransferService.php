<?php

namespace App\Services;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Bill;
use App\Models\BillMeterReading;
use App\Models\Concessionaire;
use App\Models\MeterReading;
use App\Models\OwnershipHistory;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\Billing\BillBalanceService;
use App\Support\WaterOperationsAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class OwnershipTransferService
{
    private const PROFILE = ['first_name', 'middle_name', 'last_name', 'establishment_name', 'contact_number'];

    public function __construct(
        private readonly LifecycleReadingService $readings,
        private readonly BillBalanceService $balances,
        private readonly AuditService $audit,
    ) {}

    /** Call while holding the shared service connection lock. */
    public static function assertNoPending(int $connectionId): void
    {
        if (OwnershipHistory::query()->where('service_connection_id', $connectionId)
            ->where('status', OwnershipHistory::PENDING)->exists()) {
            throw ValidationException::withMessages(['ownership_transfer' => 'An ownership transfer is awaiting settlement. Finish its authorized workflow before changing meter or owner data.']);
        }
    }

    public function prepare(Concessionaire $input, User $actor, array $data, ?string $ip = null): OwnershipHistory
    {
        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);
        $data = Validator::make($data, [
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'establishment_name' => 'nullable|string|max:150',
            'contact_number' => 'nullable|string|max:30',
            'final_reading' => ['required', 'string', 'regex:/^\d{1,11}(?:\.\d{1,3})?$/D'],
            'reason' => 'required|string|min:5|max:1000',
        ])->validate();

        return DB::transaction(function () use ($input, $actor, $data, $ip) {
            [$connection, $meter] = $this->lockCurrent($input->meter_number);
            self::assertNoPending($connection->id);
            $before = $meter->only(self::PROFILE);
            $after = [];
            foreach (self::PROFILE as $field) {
                $value = trim((string) ($data[$field] ?? ''));
                $after[$field] = $value === '' ? null : $value;
            }
            $reason = trim($data['reason']);
            if (! $after['first_name'] || ! $after['last_name'] || mb_strlen($reason) < 5 || $after === $before) {
                $this->reject('ownership_transfer', 'Enter a different owner profile and meaningful reason.');
            }
            $final = $this->readings->recordFinal($meter, $actor, ReadingType::OWNERSHIP_TRANSFER,
                now('Asia/Manila')->toDateString(), $data['final_reading'], $reason, 'final_reading', 'final_reading');
            $history = OwnershipHistory::create([
                'service_connection_id' => $connection->id, 'meter_number' => $meter->meter_number,
                'previous_owner' => $before, 'new_owner' => $after,
                'previous_ownership_version' => $connection->current_ownership_version,
                'new_ownership_version' => $connection->current_ownership_version + 1,
                'final_reading_id' => $final->id, 'status' => OwnershipHistory::PENDING,
                'reason' => $reason, 'authorized_by' => $actor->id,
            ]);
            $this->audit->record($actor, 'OWNERSHIP_TRANSFER_PREPARED', 'SERVICE_CONNECTION', $connection->id,
                'Actual transfer reading recorded; ownership unchanged pending settlement.', null,
                ['ownership_history_id' => $history->id, 'final_reading_id' => $final->id], $reason, $ip);
            return $history;
        }, 3);
    }

    public function complete(OwnershipHistory $input, User $actor, string $observation, ?string $ip = null): OwnershipHistory
    {
        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);
        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $observation)) {
            $this->reject('completion_reading', 'Enter the actual current reading (up to three decimals).');
        }

        return DB::transaction(function () use ($input, $actor, $observation, $ip) {
            [$connection, $meter] = $this->lockCurrent($input->meter_number);
            $history = OwnershipHistory::query()->lockForUpdate()->findOrFail($input->id);
            if ($history->status !== OwnershipHistory::PENDING
                || (int) $history->service_connection_id !== (int) $connection->id
                || $history->meter_number !== $meter->meter_number
                || $history->previous_ownership_version !== $connection->current_ownership_version
                || $history->new_ownership_version !== $connection->current_ownership_version + 1
                || $history->previous_owner != $meter->only(self::PROFILE)) {
                $this->reject('ownership_transfer', 'The pending ownership snapshot is no longer current.');
            }
            $final = MeterReading::query()->lockForUpdate()->findOrFail($history->final_reading_id);
            $latest = MeterReading::query()->where('meter_number', $meter->meter_number)
                ->where('status', '!=', ReadingStatus::VOIDED->value)
                ->orderByDesc('reading_date')->orderByDesc('id')->lockForUpdate()->first();
            if ($final->meter_number !== $meter->meter_number || $final->reading_type !== ReadingType::OWNERSHIP_TRANSFER
                || $final->status !== ReadingStatus::BILLED || $final->is_abnormal
                || ! $latest || (int) $latest->id !== (int) $final->id) {
                $this->reject('ownership_transfer', 'The actual final transfer reading must be billed and remain the latest effective observation.');
            }
            if (BigDecimal::of($observation)->compareTo(BigDecimal::of($final->current_reading)) !== 0) {
                $this->reject('completion_reading', 'The meter moved while settlement was pending. Review the outstanding consumption before transfer.');
            }
            $links = BillMeterReading::query()->where('meter_reading_id', $final->id)
                ->whereHas('bill', fn ($q) => $q->where('issue_status', Bill::STATUS_ISSUED))
                ->with('bill')->get();
            if ($links->count() !== 1
                || (int) $links->first()->bill->service_connection_id !== (int) $connection->id
                || $links->first()->bill->ownership_version !== $history->previous_ownership_version
                || BigDecimal::of($links->first()->included_consumption)->compareTo(BigDecimal::of($final->consumption)) !== 0) {
                $this->reject('ownership_transfer', 'A single effective bill with full final-reading coverage for the previous owner is required.');
            }

            $types = array_map(fn ($type) => $type->value, array_filter(ReadingType::cases(), fn ($type) => $type->isBillable()));
            $observations = MeterReading::query()
                ->whereHas('concessionaire', fn ($q) => $q->where('service_connection_id', $connection->id))
                ->where('status', '!=', ReadingStatus::VOIDED->value)->whereIn('reading_type', $types)
                ->orderBy('id')->lockForUpdate()->get();
            foreach ($observations as $reading) {
                $coverage = BillMeterReading::query()->where('meter_reading_id', $reading->id)
                    ->whereHas('bill', fn ($q) => $q->where('issue_status', Bill::STATUS_ISSUED)
                        ->where('service_connection_id', $connection->id)->where('issued_at', '<=', now()))
                    ->get();
                if ($reading->status !== ReadingStatus::BILLED || $reading->is_abnormal
                    || $reading->consumption === null || $coverage->count() !== 1
                    || BigDecimal::of($coverage->first()->included_consumption)->compareTo(BigDecimal::of($reading->consumption)) !== 0) {
                    $this->reject('ownership_transfer', 'All charge-bearing readings on this connection require effective and complete bill evidence.');
                }
            }
            foreach (Bill::query()->where('service_connection_id', $connection->id)->orderBy('id')->lockForUpdate()->get() as $bill) {
                if ($bill->issue_status === Bill::STATUS_DRAFT) {
                    $this->reject('ownership_transfer', 'Resolve draft bills before transfer.');
                }
                $balance = $this->balances->calculate($bill);
                if ($balance['effective'] && ($balance['outstanding_balance'] !== '0.00' || $balance['excess_settlement'] !== '0.00')) {
                    $this->reject('ownership_transfer', 'Settle all previous obligations and excess payments before transfer.');
                }
            }

            $meter->update($history->new_owner);
            $connection->update(['current_ownership_version' => $history->new_ownership_version]);
            $history->update(['status' => OwnershipHistory::COMPLETED, 'effective_date' => now('Asia/Manila')->toDateString(),
                'completed_by' => $actor->id, 'completed_at' => now()]);
            $this->audit->record($actor, 'OWNERSHIP_TRANSFER_COMPLETED', 'SERVICE_CONNECTION', $connection->id,
                'Ownership transferred after settled final bill and actual confirmation.', $history->previous_owner,
                [...$history->new_owner, 'ownership_version' => $history->new_ownership_version,
                    'ownership_history_id' => $history->id, 'final_reading_id' => $final->id, 'completion_reading' => $observation], $history->reason, $ip);
            return $history->fresh();
        }, 3);
    }

    private function lockCurrent(string $meterNumber): array
    {
        $identity = Concessionaire::query()->findOrFail($meterNumber);
        $connection = ServiceConnection::query()->lockForUpdate()->findOrFail($identity->service_connection_id);
        $meter = Concessionaire::query()->lockForUpdate()->findOrFail($meterNumber);
        if ($connection->status !== ConnectionStatus::ACTIVE || $meter->status !== MeterStatus::ACTIVE
            || (int) $meter->service_connection_id !== (int) $connection->id
            || $connection->concessionaires()->where('status', '!=', MeterStatus::REPLACED->value)->count() !== 1) {
            $this->reject('ownership_transfer', 'Transfer requires one active current meter and active connection.');
        }
        return [$connection, $meter];
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
