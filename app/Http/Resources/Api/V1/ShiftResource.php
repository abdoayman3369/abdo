<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cashbox_id' => $this->cashbox_id,
            'opened_by' => $this->opened_by,
            'closed_by' => $this->closed_by,
            'opened_at' => optional($this->opened_at)?->toIso8601String(),
            'closed_at' => optional($this->closed_at)?->toIso8601String(),
            'opening_cash' => $this->opening_cash,
            'expected_cash' => $this->expected_cash,
            'actual_counted_cash' => $this->actual_counted_cash,
            'variance' => $this->variance,
            'status' => $this->status,
            'is_locked' => $this->is_locked,
            'notes' => $this->notes,
        ];
    }
}
