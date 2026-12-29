<?php

namespace App\Services\Access;

use App\Models\IssuingPolicy;
use App\Models\StoreUserPermission;
use App\Support\ApiException;

class IssuingPolicyResolver
{
    /**
     * @return array<string, mixed>
     */
    public function resolve(StoreUserPermission $membership): array
    {
        $membership->loadMissing('role.issuingPolicy', 'role.permissions');
        $policy = $membership->role?->issuingPolicy;

        if (! $policy instanceof IssuingPolicy) {
            throw new ApiException('Issuing policy is missing for this role.', 'issuing_policy_missing', 500);
        }

        $fields = [
            'max_discount_percent',
            'max_discount_amount',
            'allow_credit_sales',
            'max_credit_limit',
            'require_manager_approval_above',
            'can_issue_posted_directly',
            'draft_only',
            'max_backdated_days',
            'can_reprint_or_void_after_shift_close',
        ];

        $resolved = [];
        foreach ($fields as $field) {
            $override = $membership->{$field};
            $resolved[$field] = $override !== null ? $override : $policy->{$field};
        }

        $resolved['permissions'] = $membership->role->permissions->pluck('name')->all();
        $resolved['role'] = $membership->role->slug;

        return $resolved;
    }

    public function can(StoreUserPermission $membership, string $permission): bool
    {
        $membership->loadMissing('role.permissions');

        return $membership->role->permissions->contains('name', $permission);
    }
}
