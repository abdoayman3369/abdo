<?php

namespace App\Http\Requests\Api\V1\Store;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateStoreRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'receipt_header' => ['nullable', 'array'],
            'fiscal_lock_date' => ['nullable', 'date'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'default_tax_rate' => ['sometimes', 'numeric'],
        ];
    }
}
