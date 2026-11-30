<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Models\CreditTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CreditTransaction
 */
class CreditTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'description' => $this->description,
            'amount' => Money::display($this->amount_nanos),
            'amount_exact' => Money::format($this->amount_nanos),
            'is_credit' => $this->amount_nanos > 0,
            'generation_prompt' => $this->generation?->prompt,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
