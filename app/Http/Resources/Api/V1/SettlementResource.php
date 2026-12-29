<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SettlementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'manufacturer_id' => $this->manufacturer_id,
            'payment_id' => $this->payment_id,
            'amount' => $this->amount,
            'business_date' => optional($this->business_date)?->toDateString(),
            'notes' => $this->notes,
        ];
    }
}
