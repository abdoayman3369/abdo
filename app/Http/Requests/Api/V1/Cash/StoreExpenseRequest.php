<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreExpenseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'cashbox_id' => ['required', 'integer'],
            'category' => ['required', 'string'],
            'amount' => ['required', 'numeric'],
            'method' => ['nullable', 'string'],
            'business_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
