<?php

namespace App\Http\Requests\Api\V1\Invoice;

use App\Http\Requests\Api\V1\ApiFormRequest;

class ApproveInvoiceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'reject' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string'],
            'payment' => ['nullable', 'array'],
            'payment.method' => ['required_with:payment', 'string'],
            'payment.amount' => ['nullable', 'numeric'],
            'payment.cashbox_id' => ['nullable', 'integer'],
        ];
    }
}
