<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IssuingPolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'max_discount_percent' => $this->max_discount_percent,
            'max_discount_amount' => $this->max_discount_amount,
            'allow_credit_sales' => $this->allow_credit_sales,
            'max_credit_limit' => $this->max_credit_limit,
            'require_manager_approval_above' => $this->require_manager_approval_above,
            'can_issue_posted_directly' => $this->can_issue_posted_directly,
            'draft_only' => $this->draft_only,
            'max_backdated_days' => $this->max_backdated_days,
            'can_reprint_or_void_after_shift_close' => $this->can_reprint_or_void_after_shift_close,
        ];
    }
}
