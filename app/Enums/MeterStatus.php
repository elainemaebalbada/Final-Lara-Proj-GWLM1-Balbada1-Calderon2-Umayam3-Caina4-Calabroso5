<?php

namespace App\Enums;

enum MeterStatus: string
{
    case ACTIVE = 'ACTIVE';
    case DISCONNECTED = 'DISCONNECTED';
    case INACTIVE = 'INACTIVE';
    case REPLACED = 'REPLACED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::DISCONNECTED => 'Disconnected',
            self::INACTIVE => 'Inactive',
            self::REPLACED => 'Replaced',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
