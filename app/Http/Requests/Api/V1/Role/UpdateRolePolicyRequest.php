<?php

namespace App\Http\Requests\Api\V1\Role;

use App\Http\Requests\Api\V1\ApiFormRequest;

class UpdateRolePolicyRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'max_discount_percent' => ['sometimes', 'numeric'],
            'max_discount_amount' => ['nullable', 'numeric'],
            'allow_credit_sales' => ['sometimes', 'boolean'],
            'max_credit_limit' => ['nullable', 'numeric'],
            'require_manager_approval_above' => ['nullable', 'numeric'],
            'can_issue_posted_directly' => ['sometimes', 'boolean'],
            'draft_only' => ['sometimes', 'boolean'],
            'max_backdated_days' => ['sometimes', 'integer'],
            'can_reprint_or_void_after_shift_close' => ['sometimes', 'boolean'],
        ];
    }
}
