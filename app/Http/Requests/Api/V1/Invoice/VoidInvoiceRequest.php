<?php

namespace App\Http\Requests\Api\V1\Invoice;

use App\Http\Requests\Api\V1\ApiFormRequest;

class VoidInvoiceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string']];
    }
}
