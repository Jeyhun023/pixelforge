<?php

namespace Tests\Feature;

use App\Billing\CreditWallet;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class GenerationPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['https://pixelforge.promptedit.dev/v1/pricing' => Http::response(PixelforgeFixtures::pricing())]);
    }

    private function userWithCredits(): User
    {
        $user = User::factory()->create();
        app(CreditWallet::class)->purchase($user, 10);

        return $user;
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('generations.create'))->assertRedirect(route('login'));
        $this->get(route('generations.index'))->assertRedirect(route('login'));
        $this->post(route('generations.store'))->assertRedirect(route('login'));
    }

    public function test_the_generate_page_shows_the_users_recent_generations(): void
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->create();
        Generation::factory()->create(); // someone else's

        $this->actingAs($user)
            ->get(route('generations.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Create')
                ->has('sizes', 3)
                ->has('qualities', 3)
                ->has('recentGenerations.data', 1));
    }

    public function test_submitting_records_the_estimate_and_queues_the_submission(): void
    {
        Queue::fake();
        $user = $this->userWithCredits();

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => '  A lighthouse  ', // trimmed to 12 characters → 3 text tokens
                'size' => '1024x1024',
                'quality' => 'medium',
                'reference_images' => ['', null],
            ])
            ->assertRedirect(route('generations.create'));

        $generation = $user->generations()->sole();
        $this->assertSame(GenerationStatus::Pending, $generation->status);
        $this->assertSame('A lighthouse', $generation->prompt);
        $this->assertSame([], $generation->reference_images);
        $this->assertSame(72_206_250, $generation->estimated_charge_nanos);
        $this->assertSame(86_275_000, $generation->max_charge_nanos);
        $this->assertTrue(Str::isUuid($generation->uuid));

        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($generation));
    }

    public function test_submitting_through_a_real_queue_reaches_pixelforge(): void
    {
        // No Queue::fake(): the sync queue serializes and runs the job like a worker would.
        Http::fake([
            'https://pixelforge.promptedit.dev/v1/pricing' => Http::response(PixelforgeFixtures::pricing()),
            'https://pixelforge.promptedit.dev/v1/generations' => function ($request) {
                return Http::response(PixelforgeFixtures::generation(
                    'gen_real_queue',
                    'queued',
                    $request['metadata']['generation_uuid'],
                ), 202);
            },
        ]);
        $user = $this->userWithCredits();

        $this->actingAs($user)
            ->post(route('generations.store'), ['prompt' => 'A lighthouse', 'size' => '1024x1024', 'quality' => 'low'])
            ->assertRedirect(route('generations.create'));

        $generation = $user->generations()->sole();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame('gen_real_queue', $generation->pixelforge_id);
    }

    public function test_invalid_input_is_rejected_before_anything_is_sent(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => str_repeat('é', 4001),
                'size' => '512x512',
                'quality' => 'ultra',
                'reference_images' => ['ftp://example.com/a.png', 'b', 'c', 'd', 'e'],
            ])
            ->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images', 'reference_images.0']);

        $this->assertSame(0, Generation::count());
        Queue::assertNothingPushed();
    }

    public function test_a_prompt_of_4000_multibyte_characters_is_allowed(): void
    {
        Queue::fake();

        $this->actingAs($this->userWithCredits())
            ->post(route('generations.store'), [
                'prompt' => str_repeat('é', 4000),
                'size' => '1024x1024',
                'quality' => 'low',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_the_estimate_endpoint_matches_what_submitting_records(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('generations.estimate', [
                'characters' => 12,
                'size' => '1024x1024',
                'quality' => 'medium',
                'reference_images' => 0,
            ]))
            ->assertOk()
            ->assertJsonPath('typical.charge_exact', '0.072206250')
            ->assertJsonPath('maximum.charge_exact', '0.086275000')
            ->assertJsonPath('typical.tokens.output_tokens', 1100);
    }

    public function test_history_only_lists_the_users_own_generations(): void
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->count(2)->create();
        Generation::factory()->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Index')
                ->has('generations.data', 2)
                ->where('generations.data.0.estimated_charge', '$0.0722')
                ->missing('generations.data.0.provider_cost_nanos'));
    }
}
