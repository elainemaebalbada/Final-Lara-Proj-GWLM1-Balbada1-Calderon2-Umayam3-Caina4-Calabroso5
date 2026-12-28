<?php

declare(strict_types=1);

namespace App\Services\Reports;

use InvalidArgumentException;

final class CsvRowEncoder
{
    /** Encode one comma-separated row of UTF-8 display strings. */
    public function encode(array $cells): string
    {
        $fields = [];

        foreach ($cells as $cell) {
            if (! is_string($cell) || str_contains($cell, "\0") || preg_match('//u', $cell) !== 1) {
                throw new InvalidArgumentException('Expected UTF-8 text without null bytes.');
            }

            // Check invisible prefixes without trimming the original data.
            if (preg_match('/\A[\p{Z}\p{Cf}\p{Cc}]*[=+@＝＋－＠\x09\x0a\x0d-]/u', $cell)) {
                $cell = "'".$cell;
            }

            $fields[] = '"'.str_replace('"', '""', $cell).'"';
        }

        return implode(',', $fields)."\r\n";
    }
}
