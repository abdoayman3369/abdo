<?php

namespace App\Http\Requests\Api\V1\Invoice;

use App\Http\Requests\Api\V1\ApiFormRequest;

class InvoicePaymentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric'],
            'method' => ['required', 'in:cash,instapay,vodafone_cash,bank_transfer,card,cheque'],
            'cashbox_id' => ['nullable', 'integer'],
            'business_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string'],
        ];
    }
}
