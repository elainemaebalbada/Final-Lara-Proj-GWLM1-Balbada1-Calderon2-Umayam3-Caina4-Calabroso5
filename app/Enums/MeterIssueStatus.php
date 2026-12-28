<?php

namespace App\Enums;

enum MeterIssueStatus: string
{
    case REPORTED = 'REPORTED';
    case UNDER_INSPECTION = 'UNDER_INSPECTION';
    case RESOLVED = 'RESOLVED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::REPORTED => 'Reported',
            self::UNDER_INSPECTION => 'Under Inspection',
            self::RESOLVED => 'Resolved',
            self::CANCELLED => 'Cancelled',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isFinal(): bool
    {
        return in_array($this, [
            self::RESOLVED,
            self::CANCELLED,
        ], true);
    }

    public function canTransitionTo(
        self $next
    ): bool {
        return match ($this) {
            self::REPORTED => in_array($next, [
                self::UNDER_INSPECTION,
                self::CANCELLED,
            ], true),

            self::UNDER_INSPECTION => in_array($next, [
                self::RESOLVED,
                self::CANCELLED,
            ], true),

            self::RESOLVED,
            self::CANCELLED => false,
        };
    }
}
