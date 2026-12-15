<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Amounts are stored as integer nanodollars. Pixelforge reports costs with
 * nine decimal places, so this holds them without rounding.
 */
final class Money
{
    public const NANOS_PER_DOLLAR = 1_000_000_000;

    /** Throws if the string is more precise than a nanodollar. */
    public static function dollarsToNanos(string $dollars): int
    {
        return BigDecimal::of($dollars)
            ->multipliedBy(self::NANOS_PER_DOLLAR)
            ->toScale(0, RoundingMode::Unnecessary)
            ->toInt();
    }

    public static function nanosToDollars(int $nanos): string
    {
        return (string) BigDecimal::ofUnscaledValue($nanos, 9);
    }

    /** Most prices are under a cent, so labels use four decimals by default. */
    public static function format(int $nanos, int $decimals = 4): string
    {
        $value = BigDecimal::ofUnscaledValue($nanos, 9)->toScale($decimals, RoundingMode::HalfUp);

        return ($nanos < 0 ? '-$' : '$').(string) $value->abs();
    }
}
