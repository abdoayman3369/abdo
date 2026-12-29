<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'method' => $this->method,
            'counterparty_type' => $this->counterparty_type,
            'counterparty_id' => $this->counterparty_id,
            'cashbox_id' => $this->cashbox_id,
            'shift_id' => $this->shift_id,
            'amount' => $this->amount,
            'unallocated_amount' => $this->unallocated_amount,
            'business_date' => optional($this->business_date)?->toDateString(),
            'reference' => $this->reference,
            'notes' => $this->notes,
            'allocations' => PaymentAllocationResource::collection($this->whenLoaded('allocations')),
        ];
    }
}
