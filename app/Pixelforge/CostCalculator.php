<?php

namespace App\Pixelforge;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Works out what Pixelforge charges, in nanodollars. Pixelforge never returns a
 * price: we multiply token counts by the published per-1M-token rates.
 */
class CostCalculator
{
    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /** @param array $pricing the body of GET /v1/pricing */
    public function __construct(private readonly array $pricing) {}

    /**
     * Cost before submitting. Two numbers:
     *  - estimate: the likely cost (text tokens = ceil(chars / 4), reasoning = middle of its range)
     *  - max: the most it can cost (text +15%, reasoning at its maximum). We hold this much credit.
     *
     * @return array{estimate: int, max: int}
     */
    public function estimate(string $prompt, string $size, string $quality, int $referenceImages): array
    {
        $tokens = $this->pricing['tokens'];

        $textTokens = (int) ceil(mb_strlen($prompt) / $tokens['characters_per_text_token']);
        // The real text count is within ±15% of the estimate. Decimal maths, not floats,
        // so 100 tokens gives exactly 115 (floats would give 114.99999999999999).
        $maxTextTokens = BigDecimal::of((string) $tokens['text_token_variance'])
            ->plus(1)
            ->multipliedBy($textTokens)
            ->toScale(0, RoundingMode::Ceiling)
            ->toInt();
        $imageTokens = $referenceImages * $tokens['per_reference_image'];
        $outputTokens = $tokens['output'][$quality][$size];
        $reasoning = $tokens['reasoning'][$quality];

        $common = [
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
        ];

        return [
            'estimate' => self::cost($common + [
                'input_text_tokens' => $textTokens,
                'reasoning_tokens' => intdiv($reasoning['min'] + $reasoning['max'], 2),
            ], $this->pricing['rates']),
            'max' => self::cost($common + [
                'input_text_tokens' => $maxTextTokens,
                'reasoning_tokens' => $reasoning['max'],
            ], $this->pricing['rates']),
        ];
    }

    /**
     * Exact cost of a finished generation, from its usage and the rates it was
     * created with (rates are fixed per generation, so we never use today's pricing here).
     */
    public static function cost(array $usage, array $rates): int
    {
        $dollars = BigDecimal::zero();

        foreach (self::TOKEN_TYPES as $type) {
            $dollars = $dollars->plus(
                BigDecimal::of($rates[$type])
                    ->multipliedBy((int) ($usage[$type] ?? 0))
                    ->dividedBy(1_000_000, 9, RoundingMode::Unnecessary)
            );
        }

        return Money::dollarsToNanos((string) $dollars);
    }
}
