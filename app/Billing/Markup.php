<?php

namespace App\Billing;

/**
 * A fraction of a nanodollar is rounded up, so the margin is never below the markup.
 */
class Markup
{
    public function __construct(private readonly int $percent) {}

    public function apply(int $providerCostNanos): int
    {
        $scaled = $providerCostNanos * (100 + $this->percent);

        return intdiv($scaled + 99, 100);
    }
}
