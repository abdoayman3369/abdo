<?php

namespace App\Http\Resources\Api\V1;

use App\Support\BalanceLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_merge([
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'address' => $this->address,
            'credit_limit' => $this->credit_limit,
            'opening_balance' => $this->opening_balance,
            'is_walk_in' => $this->is_walk_in,
            'is_active' => $this->is_active,
        ], BalanceLabel::forCustomer($this->current_balance));
    }
}
