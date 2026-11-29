<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A generation as the user sees it. Our provider cost is deliberately left out.
 *
 * @mixin Generation
 */
class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_final' => $this->status->isFinal(),
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_images,
            'estimated_charge' => Money::display($this->estimated_charge_nanos),
            'estimated_charge_exact' => Money::format($this->estimated_charge_nanos),
            'max_charge' => Money::display($this->max_charge_nanos),
            'charge' => $this->charge_nanos === null ? null : Money::display($this->charge_nanos),
            'charge_exact' => $this->charge_nanos === null ? null : Money::format($this->charge_nanos),
            'tokens' => $this->usage()?->toArray(),
            'error' => $this->error_code === null ? null : [
                'code' => $this->error_code,
                'message' => $this->error_message,
            ],
            'image_url' => $this->imageIsAvailable() ? $this->image_url : null,
            'image_expired' => $this->image_url !== null && ! $this->imageIsAvailable(),
            'created_at' => $this->created_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
