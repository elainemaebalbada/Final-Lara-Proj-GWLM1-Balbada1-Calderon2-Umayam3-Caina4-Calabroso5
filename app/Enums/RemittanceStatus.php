<?php

declare(strict_types=1);

namespace App\Enums;

enum RemittanceStatus: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case DISCREPANCY = 'DISCREPANCY';
    case RECONCILED = 'RECONCILED';
    case VOIDED = 'VOIDED';
}
