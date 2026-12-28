<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class ManilaDay
{
    public static function startUtc(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila')->utc();
    }

    // Exclusive upper bound keeps fractional seconds and excludes the next day.
    public static function nextStartUtc(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila')->addDay()->utc();
    }
}
