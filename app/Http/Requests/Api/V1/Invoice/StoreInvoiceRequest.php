<?php

namespace App\Http\Requests\Api\V1\Invoice;

use App\Http\Requests\Api\V1\ApiFormRequest;

class StoreInvoiceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return $this->invoiceRules(true);
    }

    protected function invoiceRules(bool $creating): array
    {
        return [
            'type' => [$creating ? 'required' : 'sometimes', 'in:sale,purchase,sales_return,purchase_return'],
            'counterparty_id' => ['nullable', 'integer'],
            'reference_invoice_id' => ['nullable', 'integer'],
            'cashbox_id' => ['nullable', 'integer'],
            'business_date' => ['nullable', 'date'],
            'day_reference' => ['nullable', 'date'],
            'discount' => ['nullable', 'numeric'],
            'shipping' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string'],
            'items' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required_with:items', 'integer'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric'],
            'items.*.discount' => ['nullable', 'numeric'],
            'items.*.manufacturer_id' => ['nullable', 'integer'],
        ];
    }
}
