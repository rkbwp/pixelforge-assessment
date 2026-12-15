<?php

namespace App\Pixelforge;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Pixelforge returns token counts, not prices, so the cost is tokens x the
 * per-1M-token rates.
 */
class CostCalculator
{
    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /** @param  array  $pricing  body of GET /v1/pricing */
    public function __construct(private readonly array $pricing) {}

    /**
     * "estimate" is the likely cost (reasoning at the middle of its range).
     * "max" is the worst case (text tokens +15%, reasoning at its maximum); that is what we hold.
     *
     * @return array{estimate: int, max: int}
     */
    public function estimate(string $prompt, string $size, string $quality, int $referenceImages): array
    {
        $tokens = $this->pricing['tokens'];

        $textTokens = (int) ceil(mb_strlen($prompt) / $tokens['characters_per_text_token']);
        // Decimal maths: with floats, 100 x 1.15 comes out as 114.99999999999999.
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
     * Cost of a finished generation. Uses the rates stored on the generation,
     * never today's pricing. The sum is exact; it is only rounded to the
     * nanodollar at the end, which is a no-op for the published rates.
     */
    public static function cost(array $usage, array $rates): int
    {
        $dollars = BigDecimal::zero();

        foreach (self::TOKEN_TYPES as $type) {
            $dollars = $dollars->plus(
                BigDecimal::of((string) $rates[$type])->multipliedBy((int) ($usage[$type] ?? 0))
            );
        }

        // Rates are per million tokens; dividing by 10^6 is exact at six more decimals.
        $dollars = $dollars->dividedBy(1_000_000, $dollars->getScale() + 6);

        return Money::dollarsToNanos((string) $dollars->toScale(9, RoundingMode::HalfUp));
    }
}
