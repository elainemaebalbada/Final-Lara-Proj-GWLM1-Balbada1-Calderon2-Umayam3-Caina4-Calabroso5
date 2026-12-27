<?php

namespace App\Support;

use InvalidArgumentException;

final class BillNumber
{
    /**
     * Provisional bill number format:
     * AQ-BIL-YYYYMM-NNNNN
     */
    public static function generate(
        int $year,
        int $month,
        int $sequence
    ): string {
        if ($year < 2000 || $year > 9999) {
            throw new InvalidArgumentException(
                'Invalid billing year.'
            );
        }

        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException(
                'Invalid billing month.'
            );
        }

        if ($sequence < 1 || $sequence > 99999) {
            throw new InvalidArgumentException(
                'Invalid bill sequence number.'
            );
        }

        return sprintf(
            'AQ-BIL-%04d%02d-%05d',
            $year,
            $month,
            $sequence
        );
    }

    public static function isValid(string $billNumber): bool
    {
        return preg_match(
            '/^AQ-BIL-\d{6}-\d{5}$/',
            $billNumber
        ) === 1;
    }
}
