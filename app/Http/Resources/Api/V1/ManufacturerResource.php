<?php

namespace App\Http\Resources\Api\V1;

use App\Support\BalanceLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ManufacturerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_merge([
            'id' => $this->id,
            'name' => $this->name,
            'contact_name' => $this->contact_name,
            'phone' => $this->phone,
            'tax_id' => $this->tax_id,
            'commercial_id' => $this->commercial_id,
            'opening_balance' => $this->opening_balance,
            'payment_terms' => $this->payment_terms,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
        ], BalanceLabel::forManufacturer($this->current_balance));
    }
}
