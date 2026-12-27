<?php

namespace App\Support;

use Brick\Math\BigDecimal;

final class DecimalAmount
{
    /**
     * Convert an integer or decimal string into an exact decimal value.
     * Floating-point inputs are intentionally not accepted.
     */
    public static function of(string|int $amount): BigDecimal
    {
        return BigDecimal::of($amount);
    }

    /**
     * Add two decimal amounts without floating-point arithmetic.
     */
    public static function add(
        string|int $left,
        string|int $right
    ): string {
        return self::of($left)
            ->plus(self::of($right))
            ->__toString();
    }

    /**
     * Subtract two decimal amounts without floating-point arithmetic.
     */
    public static function subtract(
        string|int $left,
        string|int $right
    ): string {
        return self::of($left)
            ->minus(self::of($right))
            ->__toString();
    }

    /**
     * Multiply two decimal amounts without floating-point arithmetic.
     */
    public static function multiply(
        string|int $left,
        string|int $right
    ): string {
        return self::of($left)
            ->multipliedBy(self::of($right))
            ->__toString();
    }

    /**
     * Compare two decimal amounts.
     * Returns -1, 0, or 1.
     */
    public static function compare(
        string|int $left,
        string|int $right
    ): int {
        return self::of($left)
            ->compareTo(self::of($right));
    }
}
