<?php

namespace App\Http\Requests\Api\V1\Party;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreManufacturerRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'contact_name' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'],
            'tax_id' => ['nullable', 'string'],
            'commercial_id' => ['nullable', 'string'],
            'opening_balance' => ['nullable', 'numeric'],
            'payment_terms' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
