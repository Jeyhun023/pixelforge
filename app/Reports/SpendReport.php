<?php

namespace App\Reports;

use App\Billing\Money;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Collection;

/**
 * What users were charged, what Pixelforge charged us, and the profit, per UTC day
 * and per user, checked against Pixelforge's own usage report (GET /v1/usage).
 *
 * Days are the UTC day a generation *completed*, because that's the day Pixelforge
 * bills it on. Only succeeded generations cost anything.
 */
final class SpendReport
{
    /** Short cache so refreshing the page doesn't eat into the 60 requests/minute limit. */
    private const int USAGE_CACHE_SECONDS = 30;

    public function __construct(
        private readonly PixelforgeClient $pixelforge,
        private readonly Cache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->ourSpend($from, $to);
        $ours = $rows->groupBy(fn (SpendRow $row) => $row->day);
        [$reported, $usageError] = $this->pixelforgeUsage($from, $to);

        // Every day with activity on either side, so a day only Pixelforge knows about shows up too.
        $dates = $ours->keys()
            ->merge(collect($reported ?? [])->filter(fn (array $day) => $day['generations'] > 0 || $day['cost'] > 0)->keys())
            ->unique()
            ->sortDesc()
            ->values();

        $days = $dates->map(fn (int|string $date) => $this->day((string) $date, $ours->get($date, collect()), $reported));

        return [
            'days' => $days->all(),
            'totals' => $this->totals($rows, $reported),
            'reconciliation' => [
                'available' => $reported !== null,
                'error' => $usageError,
                'mismatched_days' => $days->where('matches', false)->pluck('date')->values()->all(),
            ],
        ];
    }

    /**
     * Succeeded generations summed per UTC completion day and user.
     *
     * @return Collection<int, SpendRow>
     */
    private function ourSpend(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Generation::query()
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->where('generations.status', GenerationStatus::Succeeded)
            ->where('generations.completed_at', '>=', $from->startOfDay())
            ->where('generations.completed_at', '<', $to->addDay()->startOfDay())
            ->selectRaw('DATE(generations.completed_at) as day, users.id as user_id, users.name, users.email')
            ->selectRaw('COUNT(*) as generations')
            ->selectRaw('SUM(generations.charge_nanos) as charged')
            ->selectRaw('SUM(generations.provider_cost_nanos) as provider_cost')
            ->groupByRaw('DATE(generations.completed_at), users.id, users.name, users.email')
            ->orderBy('users.name')
            ->toBase()
            ->get()
            ->map(fn (object $row) => SpendRow::fromDatabase($row));
    }

    /**
     * Pixelforge's per-day figures for this API key, or null with a reason if unavailable.
     *
     * @return array{0: array<string, array{generations: int, cost: int}>|null, 1: string|null}
     */
    private function pixelforgeUsage(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $key = 'pixelforge.usage.'.$from->toDateString().'.'.$to->toDateString();

        try {
            $usage = $this->cache->remember($key, self::USAGE_CACHE_SECONDS, fn () => $this->pixelforge->usage(
                $from->toDateString(),
                $to->toDateString(),
            ));
        } catch (PixelforgeException $e) {
            return [null, "Pixelforge's usage report is unavailable right now ({$e->errorCode})."];
        }

        $days = [];

        foreach ($usage['data'] as $day) {
            $days[$day['date']] = [
                'generations' => (int) $day['generations'],
                'cost' => Money::parse($day['cost_usd']),
            ];
        }

        return [$days, null];
    }

    /**
     * @param  Collection<int, SpendRow>  $rows
     * @param  array<string, array{generations: int, cost: int}>|null  $reported
     * @return array<string, mixed>
     */
    private function day(string $date, Collection $rows, ?array $reported): array
    {
        $generations = $rows->sum(fn (SpendRow $row) => $row->generations);
        $charged = $rows->sum(fn (SpendRow $row) => $row->charged);
        $providerCost = $rows->sum(fn (SpendRow $row) => $row->providerCost);
        $pixelforge = $reported === null ? null : ($reported[$date] ?? ['generations' => 0, 'cost' => 0]);

        return [
            'date' => $date,
            'generations' => $generations,
            ...$this->amounts($charged, $providerCost),
            'pixelforge' => $pixelforge === null ? null : [
                'generations' => $pixelforge['generations'],
                'cost' => Money::format($pixelforge['cost']),
            ],
            'matches' => $pixelforge === null
                ? null
                : $pixelforge['cost'] === $providerCost && $pixelforge['generations'] === $generations,
            'users' => $rows->map(fn (SpendRow $row) => [
                'id' => $row->userId,
                'name' => $row->name,
                'email' => $row->email,
                'generations' => $row->generations,
                ...$this->amounts($row->charged, $row->providerCost),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, SpendRow>  $rows
     * @param  array<string, array{generations: int, cost: int}>|null  $reported
     * @return array<string, mixed>
     */
    private function totals(Collection $rows, ?array $reported): array
    {
        $providerCost = $rows->sum(fn (SpendRow $row) => $row->providerCost);
        $reportedCost = $reported === null ? null : array_sum(array_column($reported, 'cost'));

        return [
            'generations' => $rows->sum(fn (SpendRow $row) => $row->generations),
            ...$this->amounts($rows->sum(fn (SpendRow $row) => $row->charged), $providerCost),
            'pixelforge_cost' => $reportedCost === null ? null : Money::format($reportedCost),
            'matches' => $reportedCost === null ? null : $reportedCost === $providerCost,
        ];
    }

    /**
     * Exact nine-decimal dollar strings: operators compare these with Pixelforge's figures.
     *
     * @return array{charged: string, provider_cost: string, profit: string}
     */
    private function amounts(int $charged, int $providerCost): array
    {
        return [
            'charged' => Money::format($charged),
            'provider_cost' => Money::format($providerCost),
            'profit' => Money::format($charged - $providerCost),
        ];
    }
}
