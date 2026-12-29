<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockBalanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'product_variant_id' => $this->product_variant_id,
            'on_hand' => $this->on_hand,
            'sold_qty' => $this->sold_qty,
            'purchased_qty' => $this->purchased_qty,
            'returned_from_customers_qty' => $this->returned_from_customers_qty,
            'returned_to_manufacturers_qty' => $this->returned_to_manufacturers_qty,
            'reserved_qty' => $this->reserved_qty,
            'damaged_qty' => $this->damaged_qty,
        ];
    }
}
