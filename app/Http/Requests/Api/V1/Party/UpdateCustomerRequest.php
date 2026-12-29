<?php

namespace App\Http\Requests\Api\V1\Party;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateCustomerRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'credit_limit' => ['nullable', 'numeric'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
