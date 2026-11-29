<?php

namespace App\Pixelforge;

use App\Pixelforge\Data\Pricing;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;

/**
 * Current Pixelforge pricing, read from GET /v1/pricing rather than hardcoded.
 *
 * Cached for a few minutes. If Pixelforge can't be reached we fall back to the
 * last pricing we saw, so estimates keep working during a provider outage.
 * Estimates only: actual costs always use the rates on the generation itself.
 */
class PricingRepository
{
    private const string CACHE_KEY = 'pixelforge.pricing';

    private const string LAST_KNOWN_KEY = 'pixelforge.pricing.last_known';

    private const int TTL_SECONDS = 600;

    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly Cache $cache,
    ) {}

    /**
     * @throws PixelforgeException when pricing has never been fetched and Pixelforge is unreachable
     */
    public function current(): Pricing
    {
        $data = $this->cache->get(self::CACHE_KEY);

        if ($data === null) {
            $data = $this->refresh();
        }

        return Pricing::fromArray($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function refresh(): array
    {
        try {
            $data = $this->client->pricing();
        } catch (PixelforgeException $e) {
            $lastKnown = $this->cache->get(self::LAST_KNOWN_KEY);

            if ($lastKnown === null) {
                throw $e;
            }

            Log::warning('Pixelforge pricing unavailable, using last known pricing.', ['error' => $e->getMessage()]);

            return $lastKnown;
        }

        $this->cache->put(self::CACHE_KEY, $data, self::TTL_SECONDS);
        $this->cache->forever(self::LAST_KNOWN_KEY, $data);

        return $data;
    }
}
