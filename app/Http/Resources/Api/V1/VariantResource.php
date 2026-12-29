<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'manufacturer_id' => $this->manufacturer_id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'season' => $this->season,
            'model_code' => $this->model_code,
            'color' => $this->color,
            'size' => $this->size,
            'fabric' => $this->fabric,
            'default_cost_price' => $this->default_cost_price,
            'default_sale_price' => $this->default_sale_price,
            'average_cost' => $this->average_cost,
            'min_stock_alert' => $this->min_stock_alert,
            'is_active' => $this->is_active,
            'stock' => new StockBalanceResource($this->whenLoaded('stockBalance')),
        ];
    }
}
