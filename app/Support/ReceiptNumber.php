<?php

namespace App\Support;

use InvalidArgumentException;

final class ReceiptNumber
{
    public static function generate(int $year, int $sequence): string
    {
        if ($year < 2000 || $year > 9999) {
            throw new InvalidArgumentException('Invalid receipt year.');
        }

        if ($sequence < 1 || $sequence > 999999) {
            throw new InvalidArgumentException('Invalid receipt sequence number.');
        }

        return sprintf('AQ-REC-%04d-%06d', $year, $sequence);
    }

    public static function isValid(string $receiptNumber): bool
    {
        return preg_match('/^AQ-REC-\d{4}-\d{6}$/', $receiptNumber) === 1;
    }
}
