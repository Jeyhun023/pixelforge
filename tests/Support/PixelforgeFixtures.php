<?php

namespace Tests\Support;

/**
 * Pixelforge payloads shaped exactly like the examples in the API docs.
 */
final class PixelforgeFixtures
{
    public const array RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    /** The usage of the docs' "succeeded generation" example: costs exactly $0.305510000. */
    public const array USAGE = [
        'input_text_tokens' => 12,
        'input_image_tokens' => 765,
        'output_tokens' => 6450,
        'reasoning_tokens' => 3184,
        'total_tokens' => 10411,
    ];

    /**
     * @return array<string, mixed>
     */
    public static function pricing(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => self::RATES,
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

    /**
     * A generation object; `status` decides which fields are filled in.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function generation(string $id, string $status = 'queued', ?string $uuid = null, array $overrides = []): array
    {
        $generation = [
            'id' => $id,
            'object' => 'generation',
            'status' => $status,
            'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => $uuid === null ? [] : ['generation_uuid' => $uuid, 'user_id' => '1'],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => self::RATES,
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => in_array($status, ['processing', 'succeeded', 'failed'], true) ? '2026-11-04T14:03:13Z' : null,
            'completed_at' => in_array($status, ['succeeded', 'failed'], true) ? '2026-11-04T14:03:29Z' : null,
        ];

        if ($status === 'succeeded') {
            $generation['usage'] = self::USAGE;
            $generation['image_url'] = "https://pixelforge.promptedit.dev/images/{$id}.png?expires=9999999999&signature=abc";
            $generation['image_url_expires_at'] = now()->addDay()->utc()->format('Y-m-d\TH:i:s\Z');
        }

        if ($status === 'failed') {
            $generation['error'] = [
                'code' => 'internal_error',
                'message' => 'Something went wrong on our side while generating. You were not charged; please retry.',
            ];
        }

        return array_replace($generation, $overrides);
    }

    /**
     * @param  array<string, mixed>  $generation
     * @return array<string, mixed>
     */
    public static function event(string $eventId, string $type, array $generation): array
    {
        return [
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-11-04T14:03:29Z',
            'data' => ['object' => $generation],
        ];
    }
}
