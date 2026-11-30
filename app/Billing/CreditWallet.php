<?php

namespace App\Billing;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A user's credits, in nanodollars.
 *
 *  - balance:   the sum of their ledger (purchases minus charges); the ledger is the truth
 *  - reserved:  the maximum possible cost of their generations still in progress
 *  - available: balance minus reserved; what a new generation may spend
 *
 * The reservation is simply the in-progress generation itself, so it's released the
 * moment the generation finishes: replaced by the actual charge on success (never more
 * than the maximum) or by nothing on failure.
 */
final class CreditWallet
{
    /** Whole-dollar amounts users can buy (fake purchases, no payment). */
    public const array PURCHASE_AMOUNTS = [5, 10, 25, 50];

    public function balance(User $user): int
    {
        return (int) $user->creditTransactions()->sum('amount_nanos');
    }

    public function reserved(User $user): int
    {
        return (int) $user->generations()
            ->whereIn('status', GenerationStatus::inProgress())
            ->sum('max_charge_nanos');
    }

    public function available(User $user): int
    {
        return $this->balance($user) - $this->reserved($user);
    }

    public function purchase(User $user, int $dollars): CreditTransaction
    {
        return DB::transaction(function () use ($user, $dollars) {
            $this->lock($user);

            return $user->creditTransactions()->create([
                'type' => CreditTransactionType::Purchase,
                'amount_nanos' => $dollars * Money::NANOS_PER_DOLLAR,
                'description' => "Bought \${$dollars} of credits",
            ]);
        });
    }

    /**
     * Run $createGeneration only if the user can afford $maxCharge. The user's row is locked
     * for the check and the insert, so two simultaneous submissions can't both spend the
     * same credits.
     *
     * @template T
     *
     * @param  Closure(): T  $createGeneration  must create the in-progress generation (the reservation)
     * @return T
     *
     * @throws InsufficientCredits
     */
    public function reserve(User $user, int $maxCharge, Closure $createGeneration): mixed
    {
        return DB::transaction(function () use ($user, $maxCharge, $createGeneration) {
            $this->lock($user);

            $available = $this->available($user);

            if ($available < $maxCharge) {
                throw new InsufficientCredits($maxCharge, $available);
            }

            return $createGeneration();
        });
    }

    /**
     * For the UI.
     *
     * @return array{balance: string, reserved: string, available: string, available_exact: string, available_nanos: int}
     */
    public function summary(User $user): array
    {
        $balance = $this->balance($user);
        $reserved = $this->reserved($user);

        return [
            'balance' => Money::display($balance),
            'reserved' => Money::display($reserved),
            'available' => Money::display($balance - $reserved),
            'available_exact' => Money::format($balance - $reserved),
            'available_nanos' => $balance - $reserved,
        ];
    }

    /**
     * SELECT ... FOR UPDATE on the user row: serializes credit changes per user.
     */
    private function lock(User $user): void
    {
        User::query()->whereKey($user->getKey())->lockForUpdate()->first();
    }
}
