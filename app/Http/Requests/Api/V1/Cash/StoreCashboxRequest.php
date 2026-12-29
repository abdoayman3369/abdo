<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreCashboxRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'kind' => ['required', 'in:cash,instapay,vodafone_cash,bank_transfer,card,cheque'],
        ];
    }
}
