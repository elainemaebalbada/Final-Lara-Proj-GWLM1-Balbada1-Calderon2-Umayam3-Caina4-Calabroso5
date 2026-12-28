<?php

namespace App\Services\Billing;

use Illuminate\Support\Collection;
use InvalidArgumentException;

final class BillHistoryService
{
    private const SEARCHABLE_FIELDS = [
        'number',
        'meter_number',
        'owner_name_snapshot',
    ];

    private const FILTERABLE_FIELDS = [
        'billing_period',
        'bill_type',
        'issue_status',
    ];

    private const SORTABLE_FIELDS = [
        'number',
        'meter_number',
        'billing_period',
        'bill_type',
        'total_amount',
        'issue_status',
        'issued_at',
        'due_date',
        'created_at',
    ];

    public function search(
        Collection $bills,
        array $filters = [],
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
        int $page = 1
    ): array {
        if (!in_array($sortBy, self::SORTABLE_FIELDS, true)) {
            throw new InvalidArgumentException('Unsupported bill sort field.');
        }

        $sortDirection = strtolower($sortDirection);

        if (!in_array($sortDirection, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Sort direction must be asc or desc.');
        }

        if ($perPage < 1 || $page < 1) {
            throw new InvalidArgumentException('Pagination values must be greater than zero.');
        }

        $bills = $bills->filter(function ($bill) use ($filters) {
            foreach ($filters as $field => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                if ($field === 'search') {
                    $matched = false;

                    foreach (self::SEARCHABLE_FIELDS as $searchField) {
                        $fieldValue = data_get($bill, $searchField);

                        if (
                            $fieldValue !== null &&
                            stripos((string) $fieldValue, (string) $value) !== false
                        ) {
                            $matched = true;
                            break;
                        }
                    }

                    if (!$matched) {
                        return false;
                    }

                    continue;
                }

                if (!in_array($field, self::FILTERABLE_FIELDS, true)) {
                    throw new InvalidArgumentException(
                        "Unsupported bill filter field: {$field}"
                    );
                }

                if ((string) data_get($bill, $field) !== (string) $value) {
                    return false;
                }
            }

            return true;
        });

        $sorted = $sortDirection === 'asc'
            ? $bills->sortBy($sortBy)
            : $bills->sortByDesc($sortBy);

        $sorted = $sorted->values();

        $total = $sorted->count();
        $lastPage = (int) ceil($total / $perPage);

        $data = $sorted
            ->slice(($page - 1) * $perPage, $perPage)
            ->values();

        return [
            'data' => $data,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => max(1, $lastPage),
        ];
    }
}
