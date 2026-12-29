<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'phone' => $this->phone,
            'address' => $this->address,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'receipt_header' => $this->receipt_header,
            'fiscal_lock_date' => optional($this->fiscal_lock_date)?->toDateString(),
            'allow_negative_stock' => $this->allow_negative_stock,
            'default_tax_rate' => $this->default_tax_rate,
            'is_active' => $this->is_active,
        ];
    }
}
