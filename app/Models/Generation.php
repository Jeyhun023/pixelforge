<?php

namespace App\Models;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Pixelforge\Data\GenerationSnapshot;
use App\Pixelforge\Data\TokenUsage;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property ImageSize $size
 * @property ImageQuality $quality
 * @property list<string> $reference_images
 * @property int $estimated_charge_nanos
 * @property int $max_charge_nanos
 * @property int|null $provider_cost_nanos
 * @property int|null $charge_nanos
 * @property array<string, string>|null $rates
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property int $submit_attempts
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'pixelforge_id', 'status', 'prompt', 'size', 'quality', 'reference_images',
    'estimated_charge_nanos', 'max_charge_nanos', 'provider_cost_nanos', 'charge_nanos',
    'rates', 'input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens',
    'error_code', 'error_message', 'image_url', 'image_url_expires_at', 'submit_attempts',
    'accepted_at', 'started_at', 'completed_at',
])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'estimated_charge_nanos' => 'integer',
            'max_charge_nanos' => 'integer',
            'provider_cost_nanos' => 'integer',
            'charge_nanos' => 'integer',
            'image_url_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<CreditTransaction, $this>
     */
    public function chargeTransaction(): HasOne
    {
        return $this->hasOne(CreditTransaction::class)->where('type', CreditTransactionType::GenerationCharge);
    }

    /**
     * Find the local row a Pixelforge generation belongs to. Webhooks can arrive before
     * our POST returned (so before we know the Pixelforge id), which is why we also
     * match on the uuid we sent in metadata.
     *
     * @param  Builder<Generation>  $query
     */
    #[Scope]
    protected function matchingSnapshot(Builder $query, GenerationSnapshot $snapshot): void
    {
        $uuid = $snapshot->metadata['generation_uuid'] ?? null;

        $query->where(function (Builder $query) use ($snapshot, $uuid) {
            $query->where('pixelforge_id', $snapshot->id);

            if (is_string($uuid)) {
                $query->orWhere('uuid', $uuid);
            }
        });
    }

    public function usage(): ?TokenUsage
    {
        if ($this->output_tokens === null) {
            return null;
        }

        return new TokenUsage(
            (int) $this->input_text_tokens,
            (int) $this->input_image_tokens,
            (int) $this->output_tokens,
            (int) $this->reasoning_tokens,
        );
    }

    public function imageIsAvailable(): bool
    {
        return $this->image_url !== null
            && ($this->image_url_expires_at === null || $this->image_url_expires_at->isFuture());
    }

    /**
     * Body for POST /v1/generations.
     *
     * @return array<string, mixed>
     */
    public function toPixelforgeRequest(): array
    {
        $request = [
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'metadata' => [
                'generation_uuid' => $this->uuid,
                'user_id' => (string) $this->user_id,
            ],
        ];

        if ($this->reference_images !== []) {
            $request['reference_images'] = $this->reference_images;
        }

        return $request;
    }
}
