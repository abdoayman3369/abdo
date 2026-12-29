<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Role\UpdateRolePermissionsRequest;
use App\Http\Requests\Api\V1\Role\UpdateRolePolicyRequest;
use App\Http\Resources\Api\V1\IssuingPolicyResource;
use App\Http\Resources\Api\V1\RolePermissionsResource;
use App\Http\Resources\Api\V1\RoleResource;
use App\Models\IssuingPolicy;
use App\Models\Permission;
use App\Models\Role;

class RoleController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Role::class);

        return RoleResource::collection(Role::query()->with('permissions', 'issuingPolicy')->get());
    }

    public function permissions(Role $role)
    {
        $this->authorize('view', $role);

        return new RolePermissionsResource([
            'role' => (new RoleResource($role))->resolve(),
            'permissions' => \App\Http\Resources\Api\V1\PermissionResource::collection($role->permissions)->resolve(),
            'available' => \App\Http\Resources\Api\V1\PermissionResource::collection(Permission::query()->orderBy('name')->get())->resolve(),
        ]);
    }

    public function updatePermissions(UpdateRolePermissionsRequest $request, Role $role)
    {
        $this->authorize('update', $role);
        $data = $request->validated();
        $ids = Permission::query()->whereIn('name', $data['permissions'])->pluck('id');
        $role->permissions()->sync($ids);

        return new RoleResource($role->fresh('permissions'));
    }

    public function updatePolicy(UpdateRolePolicyRequest $request, Role $role)
    {
        $this->authorize('update', $role);
        $policy = IssuingPolicy::query()->where('role_id', $role->id)->firstOrFail();
        $policy->update($request->validated());

        return new IssuingPolicyResource($policy->fresh());
    }
}
