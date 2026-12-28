<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscrepancyStatus: string
{
    case OPEN = 'OPEN';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case RESOLVED = 'RESOLVED';
}
