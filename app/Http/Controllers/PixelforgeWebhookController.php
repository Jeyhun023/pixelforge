<?php

namespace App\Http\Controllers;

use App\Generations\GenerationSynchronizer;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\Data\GenerationSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Receives Pixelforge webhooks (signature already verified by middleware).
 *
 * Recording the event id and applying the state change happen in one
 * transaction: a duplicate delivery hits the unique event_id and does nothing,
 * and if applying fails the event isn't recorded, so Pixelforge's retry
 * gets processed properly.
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, GenerationSynchronizer $synchronizer): Response
    {
        $event = json_decode($request->getContent(), true);

        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null)) {
            abort(400, 'Malformed event.');
        }

        // e.g. `ping` from the dashboard's "Send test event": acknowledge and ignore.
        if (! str_starts_with($event['type'], 'generation.')) {
            return response()->noContent();
        }

        $object = $event['data']['object'] ?? null;

        if (! is_array($object)) {
            abort(400, 'Event has no generation object.');
        }

        $snapshot = GenerationSnapshot::fromArray($object);

        DB::transaction(function () use ($request, $event, $snapshot, $synchronizer) {
            $isNewEvent = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'pixelforge_generation_id' => $snapshot->id,
                'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt') ?: null,
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;

            if (! $isNewEvent) {
                return; // Already processed this event: a duplicate delivery.
            }

            $generation = Generation::query()->matchingSnapshot($snapshot)->lockForUpdate()->first();

            if ($generation === null) {
                Log::warning('Pixelforge webhook for an unknown generation.', [
                    'event_id' => $event['id'],
                    'pixelforge_id' => $snapshot->id,
                ]);

                return;
            }

            $synchronizer->apply($generation, $snapshot);
        });

        return response()->noContent();
    }
}
