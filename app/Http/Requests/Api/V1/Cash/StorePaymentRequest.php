<?php

namespace App\Http\Requests\Api\V1\Cash;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StorePaymentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'direction' => ['required', 'in:in,out'],
            'method' => ['required', 'in:cash,instapay,vodafone_cash,bank_transfer,card,cheque,offset'],
            'counterparty_type' => ['nullable', 'in:customer,manufacturer'],
            'counterparty_id' => ['nullable', 'integer'],
            'cashbox_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric'],
            'business_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'numeric'],
        ];
    }
}
