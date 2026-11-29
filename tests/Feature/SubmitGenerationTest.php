<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Generations\GenerationSynchronizer;
use App\Jobs\SubmitGeneration;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Pixelforge\Data\GenerationSnapshot;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use RefreshDatabase;

    private const string CREATE_URL = 'https://pixelforge.promptedit.dev/v1/generations';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.pixelforge.api_key' => 'pk_test']);
    }

    private function runJob(Generation $generation): SubmitGeneration
    {
        $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
        $job->handle(app(PixelforgeClient::class), app(GenerationSynchronizer::class));

        return $job;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function fakeError(int $status, string $code, array $headers = []): void
    {
        Http::fake([self::CREATE_URL => Http::response([
            'error' => ['type' => 'x', 'code' => $code, 'message' => "Error {$code}."],
        ], $status, $headers)]);
    }

    public function test_it_submits_with_the_generation_uuid_as_idempotency_key(): void
    {
        $generation = Generation::factory()->create(['reference_images' => ['https://example.com/a.png']]);

        Http::fake([self::CREATE_URL => Http::response(
            PixelforgeFixtures::generation('gen_new', 'queued', $generation->uuid),
            202,
        )]);

        $this->runJob($generation)->assertNotReleased();

        Http::assertSent(function (Request $request) use ($generation) {
            return $request->method() === 'POST'
                && $request->header('Idempotency-Key') === [$generation->uuid]
                && $request->hasHeader('Authorization', 'Bearer pk_test')
                && $request['metadata'] === ['generation_uuid' => $generation->uuid, 'user_id' => (string) $generation->user_id]
                && $request['reference_images'] === ['https://example.com/a.png']
                && $request['quality'] === 'medium';
        });

        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame('gen_new', $generation->pixelforge_id);
        $this->assertSame(PixelforgeFixtures::RATES, $generation->rates);
    }

    public function test_overloaded_is_retried_later_honouring_retry_after(): void
    {
        $generation = Generation::factory()->create();
        $this->fakeError(503, 'overloaded', ['Retry-After' => '2']);

        $job = $this->runJob($generation);

        $job->assertReleased();
        $this->assertGreaterThanOrEqual(2, $job->job->releaseDelay);
        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
        $this->assertSame(1, $generation->fresh()->submit_attempts);
    }

    public function test_concurrency_limit_waits_at_least_retry_after(): void
    {
        $generation = Generation::factory()->create();
        $this->fakeError(429, 'concurrency_limit_exceeded', ['Retry-After' => '5']);

        $job = $this->runJob($generation);

        $job->assertReleased();
        $this->assertGreaterThanOrEqual(5, $job->job->releaseDelay);
        $this->assertLessThanOrEqual(7, $job->job->releaseDelay);
    }

    public function test_it_gives_up_after_the_maximum_number_of_attempts(): void
    {
        $generation = Generation::factory()->create(['submit_attempts' => SubmitGeneration::MAX_ATTEMPTS - 1]);
        $this->fakeError(503, 'overloaded', ['Retry-After' => '2']);

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('overloaded', $generation->error_code);
        $this->assertSame(0, $generation->charge_nanos);
    }

    public function test_a_content_policy_rejection_fails_immediately_and_is_free(): void
    {
        $generation = Generation::factory()->create();
        $this->fakeError(400, 'content_policy_violation');

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);
        $this->assertStringContainsString('not charged', (string) $generation->error_message);
        $this->assertSame(0, $generation->charge_nanos);
    }

    public function test_the_daily_limit_is_not_retried(): void
    {
        $generation = Generation::factory()->create();
        $this->fakeError(429, 'daily_limit_exceeded');

        $this->runJob($generation)->assertNotReleased();

        $this->assertSame('daily_limit_exceeded', $generation->fresh()->error_code);
    }

    public function test_a_connection_failure_is_retried_with_the_same_key(): void
    {
        $generation = Generation::factory()->create();
        Http::fake([self::CREATE_URL => Http::failedConnection()]);

        $this->runJob($generation)->assertReleased();

        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
    }

    public function test_it_does_nothing_for_a_generation_that_was_already_accepted(): void
    {
        Http::fake();
        $generation = Generation::factory()->queued()->create();

        $this->runJob($generation);

        Http::assertNothingSent();
    }

    public function test_a_slow_create_response_cannot_undo_a_webhook_that_beat_it(): void
    {
        $generation = Generation::factory()->create();

        Http::fake(function () use ($generation) {
            // While our POST is in flight, the succeeded webhook is processed.
            app(GenerationSynchronizer::class)->sync(
                $generation,
                GenerationSnapshot::fromArray(PixelforgeFixtures::generation('gen_fast', 'succeeded', $generation->uuid)),
            );

            return Http::response(PixelforgeFixtures::generation('gen_fast', 'queued', $generation->uuid), 202);
        });

        $this->runJob($generation);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(381_887_500, $generation->charge_nanos);
        $this->assertSame(1, CreditTransaction::count());
    }
}
