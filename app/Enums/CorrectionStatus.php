<?php

namespace App\Enums;

enum CorrectionStatus: string
{
    case PENDING = 'PENDING';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case EXECUTED = 'EXECUTED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            self::EXECUTED => 'Executed',
        };
    }

    public function canBeReviewed(): bool
    {
        return $this === self::PENDING;
    }

    public function canBeExecuted(): bool
    {
        return $this === self::APPROVED;
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::REJECTED,
            self::EXECUTED => true,

            default => false,
        };
    }
}
