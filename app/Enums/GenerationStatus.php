<?php

namespace App\Enums;

/**
 * Lifecycle of a generation. `pending` is ours (not yet accepted by Pixelforge);
 * the other four mirror Pixelforge's statuses.
 *
 * pending → queued → processing → succeeded | failed
 */
enum GenerationStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    /**
     * Statuses only ever move forward, and never out of a final status. This is
     * what makes out-of-order and duplicate webhooks harmless.
     */
    public function canTransitionTo(self $next): bool
    {
        return ! $this->isFinal() && $next->rank() > $this->rank();
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Submitting',
            self::Queued => 'Queued',
            self::Processing => 'Processing',
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
        };
    }

    private function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    /**
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return [self::Pending, self::Queued, self::Processing];
    }
}
