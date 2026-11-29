<?php

namespace App\Reports;

/**
 * One user's billed generations on one UTC day, in nanodollars.
 */
final readonly class SpendRow
{
    public function __construct(
        public string $day,
        public int $userId,
        public string $name,
        public string $email,
        public int $generations,
        public int $charged,
        public int $providerCost,
    ) {}

    /**
     * From an aggregate query row. SUM() and COUNT() come back as strings on MySQL/MariaDB.
     */
    public static function fromDatabase(object $row): self
    {
        /** @var object{day: string, user_id: int|string, name: string, email: string, generations: int|string, charged: int|string, provider_cost: int|string} $row */
        return new self(
            day: (string) $row->day,
            userId: (int) $row->user_id,
            name: $row->name,
            email: $row->email,
            generations: (int) $row->generations,
            charged: (int) $row->charged,
            providerCost: (int) $row->provider_cost,
        );
    }
}
