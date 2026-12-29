<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class CloseShiftRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'actual_counted_cash' => ['required', 'numeric'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
