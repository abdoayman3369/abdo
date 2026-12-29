<?php

namespace App\Http\Requests\Api\V1\Party;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreCustomerRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'phone' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'credit_limit' => ['nullable', 'numeric'],
            'opening_balance' => ['nullable', 'numeric'],
        ];
    }
}
