<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\WebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.pixelforge.webhook_secret' => self::SECRET]);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function deliver(array $event, ?string $signature = null, int $attempt = 1): TestResponse
    {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/webhooks/pixelforge', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $signature ?? WebhookSignature::header($payload, self::SECRET, time()),
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
            'HTTP_PIXELFORGE_EVENT_TYPE' => $event['type'],
            'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => (string) $attempt,
        ], content: $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function succeededEvent(Generation $generation, string $eventId = 'evt_succeeded'): array
    {
        return PixelforgeFixtures::event(
            $eventId,
            'generation.succeeded',
            PixelforgeFixtures::generation((string) $generation->pixelforge_id, 'succeeded', $generation->uuid),
        );
    }

    public function test_it_rejects_requests_with_an_invalid_signature(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();

        $this->deliver($this->succeededEvent($generation), signature: 't='.time().',v1=forged')
            ->assertStatus(400);

        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_it_rejects_a_replayed_request_with_an_old_timestamp(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();
        $event = $this->succeededEvent($generation);
        $payload = json_encode($event, JSON_THROW_ON_ERROR);

        $this->deliver($event, signature: WebhookSignature::header($payload, self::SECRET, time() - 600))
            ->assertStatus(400);

        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
    }

    public function test_a_succeeded_event_records_the_actual_cost_and_charges_the_user(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();

        $this->deliver($this->succeededEvent($generation))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(305_510_000, $generation->provider_cost_nanos);  // $0.30551 at Pixelforge's rates
        $this->assertSame(381_887_500, $generation->charge_nanos);         // + 25%
        $this->assertSame(3184, $generation->reasoning_tokens);
        $this->assertNotNull($generation->image_url);
        $this->assertSame('2026-11-04 14:03:29', $generation->completed_at->utc()->toDateTimeString());

        $this->assertDatabaseHas('credit_transactions', [
            'generation_id' => $generation->id,
            'user_id' => $generation->user_id,
            'amount_nanos' => -381_887_500,
        ]);
    }

    public function test_a_duplicate_delivery_is_only_recorded_once(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();
        $event = $this->succeededEvent($generation);

        $this->deliver($event, attempt: 1)->assertNoContent();
        $this->deliver($event, attempt: 2)->assertNoContent();

        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(1, CreditTransaction::count());
        $this->assertSame(381_887_500, $generation->fresh()->charge_nanos);
    }

    public function test_a_second_succeeded_event_with_a_new_id_never_charges_twice(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();

        $this->deliver($this->succeededEvent($generation, 'evt_a'))->assertNoContent();
        $this->deliver($this->succeededEvent($generation, 'evt_b'))->assertNoContent();

        $this->assertSame(1, CreditTransaction::count());
    }

    public function test_a_late_processing_event_never_moves_a_generation_backwards(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();

        $this->deliver($this->succeededEvent($generation))->assertNoContent();
        $this->deliver(PixelforgeFixtures::event(
            'evt_processing',
            'generation.processing',
            PixelforgeFixtures::generation('gen_1', 'processing', $generation->uuid),
        ))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(381_887_500, $generation->charge_nanos);
    }

    public function test_a_failed_generation_costs_nothing(): void
    {
        $generation = Generation::factory()->queued('gen_1')->create();

        $this->deliver(PixelforgeFixtures::event(
            'evt_failed',
            'generation.failed',
            PixelforgeFixtures::generation('gen_1', 'failed', $generation->uuid),
        ))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->charge_nanos);
        $this->assertSame(0, $generation->provider_cost_nanos);
        $this->assertSame('internal_error', $generation->error_code);
        $this->assertSame(0, CreditTransaction::count());
    }

    public function test_a_webhook_that_arrives_before_the_create_response_is_matched_by_metadata(): void
    {
        // Our POST /v1/generations hasn't returned yet, so we don't know the Pixelforge id.
        $generation = Generation::factory()->create(['status' => GenerationStatus::Pending]);

        $this->deliver(PixelforgeFixtures::event(
            'evt_processing',
            'generation.processing',
            PixelforgeFixtures::generation('gen_early', 'processing', $generation->uuid),
        ))->assertNoContent();

        $generation->refresh();
        $this->assertSame('gen_early', $generation->pixelforge_id);
        $this->assertSame(GenerationStatus::Processing, $generation->status);
    }

    public function test_events_for_another_generation_cannot_touch_this_one(): void
    {
        $generation = Generation::factory()->queued('gen_mine')->create();

        // Claims our uuid in metadata but carries a different Pixelforge id.
        $this->deliver(PixelforgeFixtures::event(
            'evt_x',
            'generation.succeeded',
            PixelforgeFixtures::generation('gen_other', 'succeeded', $generation->uuid),
        ))->assertNoContent();

        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
        $this->assertSame(0, CreditTransaction::count());
    }

    public function test_unknown_generations_and_ping_events_are_acknowledged(): void
    {
        $this->deliver(PixelforgeFixtures::event(
            'evt_unknown',
            'generation.succeeded',
            PixelforgeFixtures::generation('gen_unknown', 'succeeded'),
        ))->assertNoContent();

        $this->deliver(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])
            ->assertNoContent();

        $this->assertSame(0, CreditTransaction::count());
    }
}
