<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscrepancyType: string
{
    case SHORTAGE = 'SHORTAGE';
    case OVERAGE = 'OVERAGE';
    case MISSING_REFERENCE = 'MISSING_REFERENCE';
    case UNVERIFIED_NONCASH = 'UNVERIFIED_NONCASH';
    case INCORRECT_RECORD = 'INCORRECT_RECORD';
    case DUPLICATE_RECORD = 'DUPLICATE_RECORD';
    case MISSING_REMITTANCE = 'MISSING_REMITTANCE';
    case OTHER = 'OTHER';
}
