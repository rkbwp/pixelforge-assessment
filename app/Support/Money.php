<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Money helpers. Internally every amount is an integer number of nanodollars
 * (1 USD = 1_000_000_000 nanodollars). Pixelforge reports costs with exactly
 * nine decimal places, so nanodollars hold them without any rounding.
 */
final class Money
{
    public const NANOS_PER_DOLLAR = 1_000_000_000;

    /** "0.046125000" -> 46125000. Throws if the string has more precision than a nanodollar. */
    public static function dollarsToNanos(string $dollars): int
    {
        return BigDecimal::of($dollars)
            ->multipliedBy(self::NANOS_PER_DOLLAR)
            ->toScale(0, RoundingMode::Unnecessary)
            ->toInt();
    }

    /** 46125000 -> "0.046125000" (exact, nine decimals, the same format Pixelforge uses). */
    public static function nanosToDollars(int $nanos): string
    {
        return (string) BigDecimal::ofUnscaledValue($nanos, 9);
    }

    /**
     * A friendly label for people: "$0.0577". Sub-cent prices need more than two
     * decimals, so we show four and keep the exact value for tooltips.
     */
    public static function format(int $nanos, int $decimals = 4): string
    {
        $value = BigDecimal::ofUnscaledValue($nanos, 9)->toScale($decimals, RoundingMode::HalfUp);

        return ($nanos < 0 ? '-$' : '$').(string) $value->abs();
    }
}
