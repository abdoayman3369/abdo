<?php

namespace App\Http\Requests\Api\V1\Party;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateManufacturerRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string'],
            'contact_name' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'],
            'tax_id' => ['nullable', 'string'],
            'commercial_id' => ['nullable', 'string'],
            'payment_terms' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
