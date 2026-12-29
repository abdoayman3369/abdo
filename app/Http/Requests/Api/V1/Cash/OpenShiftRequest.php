<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class OpenShiftRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'cashbox_id' => ['required', 'integer'],
            'opening_cash' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
