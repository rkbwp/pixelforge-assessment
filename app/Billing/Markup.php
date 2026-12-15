<?php

namespace App\Billing;

/**
 * What we charge the user for a given Pixelforge cost.
 *
 * cost x 1.25 can leave a fraction of a nanodollar (e.g. 3 nanodollars x 1.25 = 3.75).
 * We round that fraction up, so we never charge less than the 25% markup.
 * The rounding is under a billionth of a dollar per generation.
 */
class Markup
{
    public function __construct(private readonly int $percent) {}

    public function apply(int $providerCostNanos): int
    {
        $scaled = $providerCostNanos * (100 + $this->percent);

        return intdiv($scaled + 99, 100); // integer ceil(scaled / 100) for non-negative amounts
    }
}
