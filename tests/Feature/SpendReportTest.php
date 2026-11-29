<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SpendReportTest extends TestCase
{
    use RefreshDatabase;

    private const string USAGE_URL = 'https://pixelforge.promptedit.dev/v1/usage*';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC'));
    }

    private function operator(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /**
     * @param  array<string, array{0: int, 1: string}>  $days  date => [generations, cost_usd]
     */
    private function fakeUsage(array $days): void
    {
        $data = collect($days)->map(fn (array $day, string $date) => [
            'date' => $date,
            'generations' => $day[0],
            'input_text_tokens' => 0,
            'input_image_tokens' => 0,
            'output_tokens' => 0,
            'reasoning_tokens' => 0,
            'cost_usd' => $day[1],
        ])->values()->all();

        Http::fake([self::USAGE_URL => Http::response(['object' => 'usage', 'data' => $data, 'total' => []])]);
    }

    private function report(array $query = ['from' => '2026-11-28', 'to' => '2026-11-30'])
    {
        return $this->actingAs($this->operator())->get(route('admin.spend-report', $query));
    }

    public function test_only_operators_can_see_it(): void
    {
        $this->get(route('admin.spend-report'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.spend-report'))
            ->assertForbidden();
    }

    public function test_it_reports_charges_costs_and_profit_per_completion_day_and_user(): void
    {
        $alice = User::factory()->create(['name' => 'Alice']);
        $bob = User::factory()->create(['name' => 'Bob']);

        // Created on the 28th but completed on the 29th: Pixelforge bills it on the 29th.
        Generation::factory()->for($alice)->succeeded(305_510_000, CarbonImmutable::parse('2026-11-29 23:59:59', 'UTC'))
            ->create(['created_at' => '2026-11-28 23:59:00']);
        Generation::factory()->for($alice)->succeeded(53_495_000, CarbonImmutable::parse('2026-11-29 10:00:00', 'UTC'))->create();
        Generation::factory()->for($bob)->succeeded(100_000_000, CarbonImmutable::parse('2026-11-30 00:00:01', 'UTC'))->create();
        // Never billed, so never counted.
        Generation::factory()->for($bob)->failed(CarbonImmutable::parse('2026-11-30 01:00:00', 'UTC'))->create();
        Generation::factory()->for($bob)->queued()->create();

        $this->fakeUsage([
            '2026-11-28' => [0, '0.000000000'],
            '2026-11-29' => [2, '0.359005000'],
            '2026-11-30' => [1, '0.100000000'],
        ]);

        $this->report()
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/SpendReport')
                ->where('filters', ['from' => '2026-11-28', 'to' => '2026-11-30'])
                ->has('report.days', 2)
                ->where('report.days.0.date', '2026-11-30')
                ->where('report.days.0.generations', 1)
                ->where('report.days.0.charged', '0.125000000')
                ->where('report.days.0.provider_cost', '0.100000000')
                ->where('report.days.0.profit', '0.025000000')
                ->where('report.days.0.matches', true)
                ->where('report.days.0.users.0.name', 'Bob')
                ->where('report.days.1.date', '2026-11-29')
                ->where('report.days.1.generations', 2)
                ->where('report.days.1.charged', '0.448756250')
                ->where('report.days.1.provider_cost', '0.359005000')
                ->where('report.days.1.profit', '0.089751250')
                ->where('report.days.1.pixelforge.cost', '0.359005000')
                ->where('report.days.1.matches', true)
                ->has('report.days.1.users', 1)
                ->where('report.totals.generations', 3)
                ->where('report.totals.provider_cost', '0.459005000')
                ->where('report.totals.pixelforge_cost', '0.459005000')
                ->where('report.totals.matches', true)
                ->where('report.reconciliation.mismatched_days', []));
    }

    public function test_days_that_disagree_with_pixelforge_are_flagged(): void
    {
        Generation::factory()->succeeded(100_000_000, CarbonImmutable::parse('2026-11-29 12:00:00', 'UTC'))->create();

        $this->fakeUsage([
            '2026-11-28' => [1, '0.050000000'], // billed by Pixelforge, missing from our records
            '2026-11-29' => [1, '0.100000001'], // one nanodollar off
            '2026-11-30' => [0, '0.000000000'],
        ]);

        $this->report()
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('report.days', 2)
                ->where('report.days.0.date', '2026-11-29')
                ->where('report.days.0.matches', false)
                ->where('report.days.1.date', '2026-11-28')
                ->where('report.days.1.generations', 0)
                ->where('report.days.1.matches', false)
                ->where('report.totals.matches', false)
                ->where('report.reconciliation.mismatched_days', ['2026-11-29', '2026-11-28']));
    }

    public function test_it_still_shows_our_numbers_when_pixelforge_is_unavailable(): void
    {
        Generation::factory()->succeeded(100_000_000, CarbonImmutable::parse('2026-11-29 12:00:00', 'UTC'))->create();
        Http::fake([self::USAGE_URL => Http::response(['error' => ['code' => 'overloaded', 'message' => 'Busy']], 503)]);

        $this->report()
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.days.0.provider_cost', '0.100000000')
                ->where('report.days.0.pixelforge', null)
                ->where('report.days.0.matches', null)
                ->where('report.reconciliation.available', false)
                ->where('report.reconciliation.error', fn (string $error) => str_contains($error, 'overloaded')));
    }

    public function test_it_defaults_to_the_last_30_days(): void
    {
        $this->fakeUsage([]);

        $this->report([])
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters', ['from' => '2026-11-01', 'to' => '2026-11-30']));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'start_date=2026-11-01&end_date=2026-11-30'));
    }

    public function test_the_range_is_validated(): void
    {
        $this->report(['from' => '2026-11-30', 'to' => '2026-11-01'])->assertSessionHasErrors('to');
        $this->report(['from' => '2026-01-01', 'to' => '2026-11-30'])->assertSessionHasErrors('from');
        $this->report(['from' => 'yesterday'])->assertSessionHasErrors('from');
    }

    public function test_operators_are_granted_by_command(): void
    {
        $user = User::factory()->create(['email' => 'ops@example.com']);

        $this->artisan('users:admin', ['email' => 'ops@example.com'])->assertSuccessful();
        $this->assertTrue($user->fresh()->is_admin);

        $this->artisan('users:admin', ['email' => 'ops@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);

        $this->artisan('users:admin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
