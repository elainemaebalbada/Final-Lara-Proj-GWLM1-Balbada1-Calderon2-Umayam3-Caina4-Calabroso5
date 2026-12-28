<?php

declare(strict_types=1);

namespace App\Services\Reports;

use InvalidArgumentException;

final class CsvExportService
{
    public function __construct(
        private readonly CsvRowEncoder $encoder = new CsvRowEncoder,
    ) {}

    /**
     * Supply a trusted field => heading map and the full filtered result.
     * Use decimal strings for money and strings for meter numbers.
     * This helper creates CSV text only. It does not authorize or retrieve rows.
     */
    public function generate(array $columns, iterable $rows): string
    {
        if ($columns === []) {
            throw new InvalidArgumentException('Select at least one report column.');
        }

        foreach ($columns as $field => $heading) {
            if (! is_string($field) || trim($field) === '' || ! is_string($heading) || trim($heading) === '') {
                throw new InvalidArgumentException('Column names and headings must be nonblank strings.');
            }
        }

        $csv = $this->encoder->encode(array_values($columns));

        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new InvalidArgumentException('Expected an array for each report row.');
            }

            $cells = [];
            foreach ($columns as $field => $heading) {
                if (! array_key_exists($field, $row)) {
                    throw new InvalidArgumentException("Missing report field: {$field}");
                }

                $value = $row[$field];
                if ($field === 'meter_number' && ! is_string($value)) {
                    throw new InvalidArgumentException('Supply meter numbers as text.');
                }

                if ($value !== null && ! is_string($value) && ! is_int($value)) {
                    throw new InvalidArgumentException("Invalid display value for {$field}");
                }

                $cells[] = (string) $value;
            }

            $csv .= $this->encoder->encode($cells);
        }

        return $csv;
    }
}
