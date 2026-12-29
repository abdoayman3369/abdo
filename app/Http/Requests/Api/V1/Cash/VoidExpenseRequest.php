<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class VoidExpenseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string']];
    }
}
