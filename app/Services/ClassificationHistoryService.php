<?php

namespace App\Services;

use App\Models\ClassificationHistory;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Support\BillingPeriod;
use App\Support\WaterOperationsAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ClassificationHistoryService
{
    /**
     * Record a classification change.
     */
    public function recordChange(array $data): ClassificationHistory
    {
        $validated = Validator::make($data, [
            'meter_number' => [
                'required',
                'string',
                'max:50',
            ],
            'previous_classification_id' => [
                'nullable',
                'integer',
                'exists:concessionaire_classifications,id',
            ],
            'new_classification_id' => [
                'required',
                'integer',
                'exists:concessionaire_classifications,id',
            ],
            'effective_period' => [
                'required',
                'date_format:Y-m-d',
            ],
            'reason' => [
                'required',
                'string',
                'max:2000',
            ],
            'authorized_by' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ])->validate();

        $previousId = $validated['previous_classification_id'] ?? null;

        if (
            $previousId !== null
            && (int) $previousId === (int) $validated['new_classification_id']
        ) {
            throw ValidationException::withMessages([
                'new_classification_id' => 'The new classification must differ from the previous classification.',
            ]);
        }

        if (
            (int) date('d', strtotime($validated['effective_period'])) !== 1
        ) {
            throw ValidationException::withMessages([
                'effective_period' => 'The effective period must begin on the first day of a month.',
            ]);
        }

        $validated['previous_classification_id'] = $previousId;

        return DB::transaction(function () use ($validated): ClassificationHistory {
            $meter = Concessionaire::query()->findOrFail($validated['meter_number']);
            ServiceConnection::query()->lockForUpdate()->findOrFail($meter->service_connection_id);
            OwnershipTransferService::assertNoPending($meter->service_connection_id);

            return ClassificationHistory::create($validated);
        });
    }

    /**
     * Record the initial assignment inside the registration transaction.
     *
     * Do not call this for historical changes or an already assigned meter.
     */
    public function recordInitialAssignment(
        Concessionaire $meter,
        User $actor
    ): ClassificationHistory {
        abort_unless(WaterOperationsAccess::allows($actor, 'administer'), 403);

        if (! $meter->exists || (int) $meter->registered_by !== (int) $actor->id) {
            throw ValidationException::withMessages([
                'classification_id' => 'An initial assignment requires a registered meter and its registering administrator.',
            ]);
        }

        if (ClassificationHistory::query()->where('meter_number', $meter->meter_number)->exists()) {
            throw ValidationException::withMessages([
                'classification_id' => 'This meter already has classification history.',
            ]);
        }

        return $this->recordChange([
            'meter_number' => $meter->meter_number,
            'previous_classification_id' => null,
            'new_classification_id' => $meter->classification_id,
            'effective_period' => $meter->installation_date->format('Y-m-01'),
            'reason' => 'Initial classification recorded from concessionaire registration.',
            'authorized_by' => $actor->id,
        ]);
    }

    /**
     * Resolve classification as of the first day of a billing period.
     *
     * Historical/inactive classifications remain valid for existing assignments.
     * Never fall back to the current classification when history is incomplete.
     */
    public function resolveForPeriod(
        string $meterNumber,
        string $billingPeriod
    ): ConcessionaireClassification {
        if (! BillingPeriod::isValidDate($billingPeriod) || ! str_ends_with($billingPeriod, '-01')) {
            throw ValidationException::withMessages([
                'billing_period' => 'The billing period must be the first day of a valid month.',
            ]);
        }

        $meter = Concessionaire::query()->findOrFail($meterNumber);
        $installationPeriod = $meter->installation_date->format('Y-m-01');

        if ($billingPeriod < $installationPeriod) {
            throw ValidationException::withMessages([
                'billing_period' => 'The billing period precedes meter installation.',
            ]);
        }

        $history = ClassificationHistory::query()
            ->where('meter_number', $meterNumber)
            ->whereDate('effective_period', '<=', $billingPeriod)
            ->orderBy('effective_period')
            ->orderBy('id')
            ->get();

        $classificationId = null;
        foreach ($history as $entry) {
            if ($classificationId === null) {
                if ($entry->previous_classification_id !== null
                    || $entry->effective_period->format('Y-m-d') !== $installationPeriod) {
                    $this->invalidHistory();
                }
            } elseif ((int) $entry->previous_classification_id !== $classificationId
                || (int) $entry->new_classification_id === $classificationId) {
                $this->invalidHistory();
            }

            if ($entry->effective_period->day !== 1) {
                $this->invalidHistory();
            }

            $classificationId = (int) $entry->new_classification_id;
        }

        if ($classificationId === null) {
            $this->invalidHistory();
        }

        return ConcessionaireClassification::query()->findOrFail($classificationId);
    }

    private function invalidHistory(): never
    {
        throw ValidationException::withMessages([
            'classification_id' => 'Classification history is missing or inconsistent for this meter and period. Review the history before billing.',
        ]);
    }

    /**
     * Retrieve history for a specific meter number.
     */
    public function getHistoryForMeter(
        string $meterNumber
    ): Builder {
        return ClassificationHistory::query()
            ->with([
                'previousClassification',
                'newClassification',
                'authorizer',
            ])
            ->where('meter_number', $meterNumber)
            ->orderByDesc('effective_period')
            ->orderByDesc('id');
    }

    /**
     * Search and filter classification history.
     */
    public function searchHistory(
        array $filters = [],
        int $perPage = 10
    ): LengthAwarePaginator {
        $validated = Validator::make($filters, [
            'meter_number' => ['nullable', 'string', 'max:50'],
            'classification_id' => [
                'nullable',
                'integer',
                'exists:concessionaire_classifications,id',
            ],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        if (
            ! empty($validated['date_from'])
            && ! empty($validated['date_to'])
            && $validated['date_from'] > $validated['date_to']
        ) {
            throw ValidationException::withMessages([
                'date_to' => 'The ending date must not be earlier than the starting date.',
            ]);
        }

        $perPage = max(1, min($perPage, 100));

        $query = ClassificationHistory::query()
            ->with([
                'previousClassification',
                'newClassification',
                'authorizer',
            ]);

        if (! empty($validated['meter_number'])) {
            $query->where(
                'meter_number',
                'like',
                '%'.trim($validated['meter_number']).'%'
            );
        }

        if (! empty($validated['classification_id'])) {
            $classificationId = $validated['classification_id'];

            $query->where(function (Builder $builder) use (
                $classificationId
            ) {
                $builder
                    ->where(
                        'previous_classification_id',
                        $classificationId
                    )
                    ->orWhere(
                        'new_classification_id',
                        $classificationId
                    );
            });
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate(
                'effective_period',
                '>=',
                $validated['date_from']
            );
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate(
                'effective_period',
                '<=',
                $validated['date_to']
            );
        }

        return $query
            ->orderByDesc('effective_period')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
