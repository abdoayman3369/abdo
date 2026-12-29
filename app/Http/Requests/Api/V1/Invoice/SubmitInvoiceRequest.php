<?php

namespace App\Http\Requests\Api\V1\Invoice;

use App\Http\Requests\Api\V1\ApiFormRequest;

class SubmitInvoiceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'payment' => ['nullable', 'array'],
            'payment.method' => ['required_with:payment', 'string'],
            'payment.amount' => ['nullable', 'numeric'],
            'payment.cashbox_id' => ['nullable', 'integer'],
        ];
    }
}
