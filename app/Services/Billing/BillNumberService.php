<?php

namespace App\Services\Billing;

use App\Support\BillNumber;
use InvalidArgumentException;

final class BillNumberService
{
    public function generate(
        int $year,
        int $month,
        int $sequence
    ): string {
        return BillNumber::generate(
            $year,
            $month,
            $sequence
        );
    }

    public function isValid(string $billNumber): bool
    {
        return BillNumber::isValid($billNumber);
    }

    public function validate(string $billNumber): string
    {
        if (!$this->isValid($billNumber)) {
            throw new InvalidArgumentException(
                'Bill number must follow AQ-BIL-YYYYMM-NNNNN format.'
            );
        }

        return $billNumber;
    }
}
