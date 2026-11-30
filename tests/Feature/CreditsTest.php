<?php

namespace Tests\Feature;

use App\Billing\CreditWallet;
use App\Enums\GenerationStatus;
use App\Generations\GenerationSynchronizer;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\Data\GenerationSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class CreditsTest extends TestCase
{
    use RefreshDatabase;

    private CreditWallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet = app(CreditWallet::class);
        Http::fake(['https://pixelforge.promptedit.dev/v1/pricing' => Http::response(PixelforgeFixtures::pricing())]);
        Queue::fake();
    }

    /**
     * Medium square, 12 characters: estimated $0.07220625, at most $0.086275.
     */
    private function submit(User $user)
    {
        return $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
        ]);
    }

    public function test_buying_credits_adds_them_to_the_balance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['amount' => 10])->assertRedirect();

        $this->assertSame(10_000_000_000, $this->wallet->balance($user));
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $user->id, 'type' => 'purchase', 'amount_nanos' => 10_000_000_000]);
    }

    public function test_only_the_offered_amounts_can_be_bought(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['amount' => 1_000_000])->assertSessionHasErrors('amount');
        $this->actingAs($user)->post(route('credits.store'), ['amount' => -5])->assertSessionHasErrors('amount');

        $this->assertSame(0, $this->wallet->balance($user));
    }

    public function test_generating_is_blocked_when_the_user_cannot_afford_the_maximum_cost(): void
    {
        $user = User::factory()->create();

        $this->submit($user)->assertSessionHasErrors('credits');

        $this->assertSame(0, Generation::count());
        Queue::assertNothingPushed();
    }

    public function test_exactly_enough_credits_is_enough(): void
    {
        $user = User::factory()->create();
        $user->creditTransactions()->create(['type' => 'purchase', 'amount_nanos' => 86_275_000]);

        $this->submit($user)->assertSessionHasNoErrors();

        $this->assertSame(1, Generation::count());
        Queue::assertPushed(SubmitGeneration::class);
    }

    public function test_in_progress_generations_reserve_their_maximum_cost(): void
    {
        $user = User::factory()->create();
        $user->creditTransactions()->create(['type' => 'purchase', 'amount_nanos' => 150_000_000]);

        $this->submit($user)->assertSessionHasNoErrors();

        // $0.15 - $0.086275 reserved = $0.063725 available: not enough for a second one.
        $this->assertSame(86_275_000, $this->wallet->reserved($user));
        $this->assertSame(63_725_000, $this->wallet->available($user));
        $this->submit($user)->assertSessionHasErrors('credits');
        $this->assertSame(1, Generation::count());
    }

    public function test_finishing_replaces_the_reservation_with_the_actual_charge(): void
    {
        $user = User::factory()->create();
        $user->creditTransactions()->create(['type' => 'purchase', 'amount_nanos' => 1_000_000_000]);
        $this->submit($user);
        $generation = Generation::sole();

        app(GenerationSynchronizer::class)->sync($generation, GenerationSnapshot::fromArray(
            PixelforgeFixtures::generation('gen_1', 'succeeded', $generation->uuid),
        ));

        $this->assertSame(0, $this->wallet->reserved($user));
        $this->assertSame(1_000_000_000 - 381_887_500, $this->wallet->balance($user));
        $this->assertSame($this->wallet->balance($user), $this->wallet->available($user));
    }

    public function test_a_failed_generation_releases_its_reservation_for_free(): void
    {
        $user = User::factory()->create();
        $user->creditTransactions()->create(['type' => 'purchase', 'amount_nanos' => 1_000_000_000]);
        $this->submit($user);
        $generation = Generation::sole();

        app(GenerationSynchronizer::class)->reject($generation, 'content_policy_violation', 'Rejected.');

        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
        $this->assertSame(1_000_000_000, $this->wallet->available($user));
    }

    public function test_the_credits_page_lists_the_ledger_and_every_page_shares_the_balance(): void
    {
        $user = User::factory()->create();
        $this->wallet->purchase($user, 25);
        Generation::factory()->for($user)->succeeded(53_495_000)->create();
        $user->creditTransactions()->create([
            'type' => 'generation_charge',
            'generation_id' => Generation::sole()->id,
            'amount_nanos' => -66_868_750,
            'description' => 'Image generation',
        ]);

        $this->actingAs($user)
            ->get(route('credits.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('credits/Index')
                ->where('amounts', CreditWallet::PURCHASE_AMOUNTS)
                ->has('transactions.data', 2)
                ->where('transactions.data.0.amount', '-$0.0669')
                ->where('transactions.data.1.amount', '$25.0000')
                ->where('credits.balance', '$24.9331')
                ->where('credits.available_nanos', 25_000_000_000 - 66_868_750));
    }
}
