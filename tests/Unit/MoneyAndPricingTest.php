<?php

use App\Billing\Markup;
use App\Pixelforge\CostCalculator;
use App\Pixelforge\WebhookSignature;
use App\Support\Money;
use Tests\Support\Pixelforge;

it('converts between dollar strings and nanodollars exactly', function () {
    expect(Money::dollarsToNanos('0.046125000'))->toBe(46_125_000)
        ->and(Money::nanosToDollars(46_125_000))->toBe('0.046125000')
        ->and(Money::format(57_656_250))->toBe('$0.0577');
});

it('matches the most-expensive example in the Pixelforge docs', function () {
    // high, 1536x1024, 400-character prompt, 2 reference images => max $0.373875
    $quote = (new CostCalculator(Pixelforge::pricing()))
        ->estimate(str_repeat('a', 400), '1536x1024', 'high', 2);

    expect($quote['max'])->toBe(373_875_000)
        // likely cost: 100 text tokens and the middle of the reasoning range (4,500)
        ->and($quote['estimate'])->toBe(330_050_000);
});

it('counts characters, not bytes, for text tokens', function () {
    $calculator = new CostCalculator(Pixelforge::pricing());

    // 4 emoji are 4 characters = 1 token, even though they are 16 bytes.
    expect($calculator->estimate('😀😀😀😀', '1024x1024', 'low', 0)['max'])
        ->toBe($calculator->estimate('abcd', '1024x1024', 'low', 0)['max']);
});

it('prices a finished generation from its usage and its own rates', function () {
    $generation = Pixelforge::generation('succeeded');

    // 12 x $5 + 765 x $10 + 6450 x $40 + 3184 x $12.50, all per 1M tokens = $0.30551
    expect(CostCalculator::cost($generation['usage'], $generation['rates']))->toBe(305_510_000);
});

it('uses the rates on the generation, not today\'s prices', function () {
    $rates = ['input_text_tokens' => '6.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'];

    expect(CostCalculator::cost(['input_text_tokens' => 1_000_000], $rates))->toBe(6_000_000_000);
});

it('adds 25% and rounds any fraction of a nanodollar up', function () {
    $markup = new Markup(25);

    expect($markup->apply(305_510_000))->toBe(381_887_500)
        ->and($markup->apply(3))->toBe(4)   // 3.75 -> 4
        ->and($markup->apply(4))->toBe(5)   // exact
        ->and($markup->apply(0))->toBe(0);
});

it('verifies webhook signatures', function () {
    $verifier = new WebhookSignature(Pixelforge::SECRET, 300);
    $body = '{"id":"evt_1"}';
    $now = 1_800_000_000;

    expect($verifier->isValid($body, Pixelforge::signature($body, $now), $now))->toBeTrue()
        ->and($verifier->isValid($body.' ', Pixelforge::signature($body, $now), $now))->toBeFalse()
        ->and($verifier->isValid($body, Pixelforge::signature($body, $now, 'whsec_other'), $now))->toBeFalse()
        ->and($verifier->isValid($body, Pixelforge::signature($body, $now - 301), $now))->toBeFalse()
        ->and($verifier->isValid($body, null, $now))->toBeFalse()
        ->and((new WebhookSignature(null, 300))->isValid($body, Pixelforge::signature($body, $now), $now))->toBeFalse();
});

it('does not crash on rates with more decimals than a nanodollar can hold', function () {
    $rates = ['input_text_tokens' => '5.0001', 'input_image_tokens' => '0', 'output_tokens' => '0', 'reasoning_tokens' => '0'];

    // 1 token x $5.0001 / 1M = $0.0000050001, rounded to the nanodollar
    expect(CostCalculator::cost(['input_text_tokens' => 1], $rates))->toBe(5_000);
});
