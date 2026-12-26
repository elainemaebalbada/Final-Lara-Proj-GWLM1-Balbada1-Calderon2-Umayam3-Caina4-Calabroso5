<?php

namespace App\Services;

use App\Models\ClassificationHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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

        return ClassificationHistory::create($validated);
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
