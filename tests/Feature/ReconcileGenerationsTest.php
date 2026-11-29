<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class ReconcileGenerationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_polls_generations_whose_webhooks_never_arrived(): void
    {
        $generation = Generation::factory()->queued('gen_lost')->create();
        $this->travel(5)->minutes();

        Http::fake(['https://pixelforge.promptedit.dev/v1/generations/gen_lost' => Http::response(
            PixelforgeFixtures::generation('gen_lost', 'succeeded', $generation->uuid),
        )]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(381_887_500, $generation->charge_nanos);
    }

    public function test_it_leaves_recently_updated_generations_to_their_webhooks(): void
    {
        Http::fake();
        Generation::factory()->queued()->create();

        $this->artisan('generations:reconcile')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_it_redispatches_submissions_that_seem_stuck(): void
    {
        Queue::fake();
        $generation = Generation::factory()->create(['status' => GenerationStatus::Pending]);
        $this->travel(5)->minutes();

        $this->artisan('generations:reconcile')->assertSuccessful();

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($generation));
    }
}
