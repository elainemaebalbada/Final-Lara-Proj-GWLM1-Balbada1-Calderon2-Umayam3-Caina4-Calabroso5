<?php

namespace App\Enums;

enum ConnectionStatus: string
{
    case ACTIVE = 'ACTIVE';
    case DISCONNECTED = 'DISCONNECTED';
    case INACTIVE = 'INACTIVE';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::DISCONNECTED => 'Disconnected',
            self::INACTIVE => 'Inactive',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
