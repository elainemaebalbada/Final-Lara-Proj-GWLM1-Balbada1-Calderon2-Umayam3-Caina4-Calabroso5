<?php

namespace App\Enums;

enum StaffDesignation: string
{
    case COLLECTOR = 'COLLECTOR';
    case TREASURER = 'TREASURER';
    case METER_READER = 'METER_READER';

    public function label(): string
    {
        return match ($this) {
            self::COLLECTOR => 'Collector',
            self::TREASURER => 'Treasurer',
            self::METER_READER => 'Meter Reader',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
