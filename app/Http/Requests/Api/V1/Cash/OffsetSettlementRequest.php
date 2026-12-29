<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class OffsetSettlementRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'required_without:manufacturer_id'],
            'manufacturer_id' => ['nullable', 'integer', 'required_without:customer_id'],
            'amount' => ['required', 'numeric'],
            'business_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'numeric'],
            'manufacturer_allocations' => ['nullable', 'array'],
            'manufacturer_allocations.*.invoice_id' => ['required_with:manufacturer_allocations', 'integer'],
            'manufacturer_allocations.*.amount' => ['required_with:manufacturer_allocations', 'numeric'],
        ];
    }
}
