<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateVariantRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'manufacturer_id' => ['sometimes', 'integer'],
            'sku' => ['sometimes', 'string'],
            'barcode' => ['nullable', 'string'],
            'season' => ['sometimes', 'in:SS,FW,All'],
            'model_code' => ['nullable', 'string'],
            'color' => ['nullable', 'string'],
            'size' => ['nullable', 'string'],
            'fabric' => ['nullable', 'string'],
            'default_cost_price' => ['sometimes', 'numeric'],
            'default_sale_price' => ['sometimes', 'numeric'],
            'min_stock_alert' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
