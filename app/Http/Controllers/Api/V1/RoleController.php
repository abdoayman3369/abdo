<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\IssuingPolicy;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index()
    {
        return Role::query()->with('permissions', 'issuingPolicy')->get();
    }

    public function permissions(Role $role)
    {
        return [
            'role' => $role,
            'permissions' => $role->permissions,
            'available' => Permission::query()->orderBy('name')->get(),
        ];
    }

    public function updatePermissions(Request $request, Role $role)
    {
        $data = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string'],
        ]);
        $ids = Permission::query()->whereIn('name', $data['permissions'])->pluck('id');
        $role->permissions()->sync($ids);

        return $role->fresh('permissions');
    }

    public function updatePolicy(Request $request, Role $role)
    {
        $policy = IssuingPolicy::query()->where('role_id', $role->id)->firstOrFail();
        $data = $request->validate([
            'max_discount_percent' => ['sometimes', 'numeric'],
            'max_discount_amount' => ['nullable', 'numeric'],
            'allow_credit_sales' => ['sometimes', 'boolean'],
            'max_credit_limit' => ['nullable', 'numeric'],
            'require_manager_approval_above' => ['nullable', 'numeric'],
            'can_issue_posted_directly' => ['sometimes', 'boolean'],
            'draft_only' => ['sometimes', 'boolean'],
            'max_backdated_days' => ['sometimes', 'integer'],
            'can_reprint_or_void_after_shift_close' => ['sometimes', 'boolean'],
        ]);
        $policy->update($data);

        return $policy->fresh();
    }
}
