<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cashbox_id' => $this->cashbox_id,
            'shift_id' => $this->shift_id,
            'category' => $this->category,
            'amount' => $this->amount,
            'business_date' => optional($this->business_date)?->toDateString(),
            'notes' => $this->notes,
            'voided_at' => optional($this->voided_at)?->toIso8601String(),
            'void_reason' => $this->void_reason,
        ];
    }
}
