<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value ?? $this->type,
            'status' => $this->status?->value ?? $this->status,
            'number' => $this->number,
            'counterparty_type' => $this->counterparty_type,
            'counterparty_id' => $this->counterparty_id,
            'reference_invoice_id' => $this->reference_invoice_id,
            'cashbox_id' => $this->cashbox_id,
            'shift_id' => $this->shift_id,
            'business_date' => optional($this->business_date)?->toDateString(),
            'day_reference' => optional($this->day_reference)?->toDateString(),
            'subtotal' => $this->subtotal,
            'discount' => $this->discount,
            'tax' => $this->tax,
            'shipping' => $this->shipping,
            'total' => $this->total,
            'paid_amount' => $this->paid_amount,
            'remaining_amount' => $this->remaining_amount,
            'notes' => $this->notes,
            'issued_by' => $this->issued_by,
            'approved_by' => $this->approved_by,
            'discounted_by' => $this->discounted_by,
            'voided_by' => $this->voided_by,
            'items' => InvoiceItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
