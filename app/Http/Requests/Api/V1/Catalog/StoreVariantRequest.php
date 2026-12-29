<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreVariantRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'manufacturer_id' => ['required', 'integer'],
            'sku' => ['required', 'string'],
            'barcode' => ['nullable', 'string'],
            'season' => ['required', 'in:SS,FW,All'],
            'model_code' => ['nullable', 'string'],
            'color' => ['nullable', 'string'],
            'size' => ['nullable', 'string'],
            'fabric' => ['nullable', 'string'],
            'default_cost_price' => ['required', 'numeric'],
            'default_sale_price' => ['required', 'numeric'],
            'min_stock_alert' => ['nullable', 'integer'],
        ];
    }
}
