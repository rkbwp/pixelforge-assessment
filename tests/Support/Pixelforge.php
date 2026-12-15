<?php

namespace Tests\Support;

/** Fixtures copied from the Pixelforge API docs (15 Dec 2026). */
class Pixelforge
{
    public const SECRET = 'whsec_test_secret';

    public static function pricing(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }

    /** A generation object as Pixelforge returns it. */
    public static function generation(string $status, array $overrides = []): array
    {
        $object = [
            'id' => 'gen_TEST1',
            'object' => 'generation',
            'status' => $status,
            'prompt' => 'A lighthouse',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => self::pricing()['rates'],
            'error' => null,
            'created_at' => '2026-12-15T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ];

        if ($status === 'succeeded') {
            $object['image_url'] = 'https://pixelforge.promptedit.dev/images/gen_TEST1.png?expires=1&signature=x';
            $object['image_url_expires_at'] = now()->addDay()->toIso8601ZuluString();
            $object['completed_at'] = '2026-12-15T10:00:20Z';
            // The "succeeded generation" example from the docs.
            $object['usage'] = [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ];
        }

        if ($status === 'failed') {
            $object['completed_at'] = '2026-12-15T10:00:20Z';
            $object['error'] = ['code' => 'internal_error', 'message' => 'Something went wrong on our side.'];
        }

        return array_replace_recursive($object, $overrides);
    }

    public static function event(string $id, array $generation): array
    {
        return [
            'id' => $id,
            'object' => 'event',
            'type' => 'generation.'.$generation['status'],
            'created_at' => '2026-12-15T10:00:20Z',
            'data' => ['object' => $generation],
        ];
    }

    public static function signature(string $body, ?int $timestamp = null, string $secret = self::SECRET): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function error(string $type, string $code, string $message = 'error'): array
    {
        return ['error' => ['type' => $type, 'code' => $code, 'message' => $message]];
    }
}
