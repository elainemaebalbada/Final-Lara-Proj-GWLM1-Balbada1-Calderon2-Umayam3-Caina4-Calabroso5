<?php

namespace App\Enums;

enum ReadingType: string
{
    case INITIAL = 'INITIAL';
    case REGULAR = 'REGULAR';
    case REPLACEMENT_FINAL = 'REPLACEMENT_FINAL';
    case OWNERSHIP_TRANSFER = 'OWNERSHIP_TRANSFER';
    case DISCONNECTION_FINAL = 'DISCONNECTION_FINAL';
    case RECONNECTION = 'RECONNECTION';
    case CLOSURE_FINAL = 'CLOSURE_FINAL';
    case RECOVERY = 'RECOVERY';

    public function label(): string
    {
        return match ($this) {
            self::INITIAL => 'Initial Reading',
            self::REGULAR => 'Regular Reading',
            self::REPLACEMENT_FINAL => 'Replacement Final Reading',
            self::OWNERSHIP_TRANSFER => 'Ownership Transfer Reading',
            self::DISCONNECTION_FINAL => 'Disconnection Final Reading',
            self::RECONNECTION => 'Reconnection Baseline',
            self::CLOSURE_FINAL => 'Closure Final Reading',
            self::RECOVERY => 'Recovery Reading',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isBillable(): bool
    {
        return in_array($this, [
            self::REGULAR,
            self::REPLACEMENT_FINAL,
            self::OWNERSHIP_TRANSFER,
            self::DISCONNECTION_FINAL,
            self::CLOSURE_FINAL,
            self::RECOVERY,
        ], true);
    }
}
