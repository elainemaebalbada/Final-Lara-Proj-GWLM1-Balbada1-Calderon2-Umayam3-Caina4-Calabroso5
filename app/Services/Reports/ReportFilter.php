<?php

declare(strict_types=1);

namespace App\Services\Reports;

use InvalidArgumentException;

final class ReportFilter
{
    private const FIELDS = ['classification_id', 'meter_number', 'owner', 'status', 'payment_method', 'collector_id'];

    /**
     * Sample rows use report_date (YYYY-MM-DD) for the selected report's business date.
     * Exact filters are combined with AND. This does not authorize access.
     */
    public function apply(iterable $rows, string $start, string $end, array $filters = []): array
    {
        $this->validateDate($start);
        $this->validateDate($end);

        if ($start > $end) {
            throw new InvalidArgumentException('Start date must be on or before end date.');
        }

        foreach ($filters as $key => $value) {
            if (! in_array($key, self::FIELDS, true)) {
                throw new InvalidArgumentException('Unsupported report filter.');
            }

            $this->normalize($key, $value);
        }

        $matches = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new InvalidArgumentException('Expected a report row.');
            }

            $date = $row['report_date'] ?? null;
            $this->validateDate($date);

            if ($date < $start || $date > $end) {
                continue;
            }

            foreach ($filters as $key => $value) {
                if (! isset($row[$key]) || $this->normalize($key, $row[$key]) !== (string) $value) {
                    continue 2;
                }
            }

            $matches[] = $row;
        }

        return $matches;
    }

    private function normalize(string $key, mixed $value): string
    {
        if (in_array($key, ['collector_id', 'classification_id'], true) && is_int($value)) {
            return (string) $value;
        }

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Expected nonblank text for {$key}.");
        }

        return $value;
    }

    private function validateDate(mixed $date): void
    {
        if (! is_string($date) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException('Expected a valid YYYY-MM-DD report date.');
        }
    }
}
