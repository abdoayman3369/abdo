<?php

namespace App\Http\Requests\Api\V1\User;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateIssuingPolicyRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'max_discount_percent' => ['nullable', 'numeric'],
            'max_discount_amount' => ['nullable', 'numeric'],
            'allow_credit_sales' => ['nullable', 'boolean'],
            'max_credit_limit' => ['nullable', 'numeric'],
            'require_manager_approval_above' => ['nullable', 'numeric'],
            'can_issue_posted_directly' => ['nullable', 'boolean'],
            'draft_only' => ['nullable', 'boolean'],
            'max_backdated_days' => ['nullable', 'integer'],
            'can_reprint_or_void_after_shift_close' => ['nullable', 'boolean'],
        ];
    }
}
