<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\StoreUserRequest;
use App\Http\Requests\Api\V1\User\UpdateIssuingPolicyRequest;
use App\Http\Requests\Api\V1\User\UpdateUserRequest;
use App\Http\Resources\Api\V1\MessageResource;
use App\Http\Resources\Api\V1\StoreUserResource;
use App\Http\Resources\Api\V1\UserIssuingPolicyResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Role;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Services\Access\IssuingPolicyResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\CurrentStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', User::class);
        $ids = StoreUserPermission::query()->pluck('user_id');

        return UserResource::collection(User::query()->whereIn('id', $ids)->get());
    }

    public function store(StoreUserRequest $request, CurrentStore $currentStore, AuditLogger $audit)
    {
        $this->authorize('create', User::class);
        $data = $request->validated();
        $role = Role::query()->findOrFail($data['role_id']);

        $user = DB::transaction(function () use ($data, $role, $currentStore) {
            $user = User::query()->firstOrCreate(
                ['email' => $data['email']],
                ['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'password' => $data['password'], 'is_active' => true]
            );
            StoreUserPermission::query()->updateOrCreate(
                ['store_id' => $currentStore->id(), 'user_id' => $user->id],
                ['role_id' => $role->id, 'status' => 'active']
            );
            if (! $user->current_store_id) {
                $user->current_store_id = $currentStore->id();
                $user->save();
            }

            return $user;
        });

        $audit->record('user.attached', $user);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function show(int $user)
    {
        $model = User::query()->findOrFail($user);
        $this->authorize('view', $model);
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();

        return new StoreUserResource([
            'user' => (new UserResource($model))->resolve(),
            'membership' => (new \App\Http\Resources\Api\V1\MembershipResource($membership->load('role')))->resolve(),
        ]);
    }

    public function update(UpdateUserRequest $request, int $user, AuditLogger $audit)
    {
        $model = User::query()->findOrFail($user);
        $this->authorize('update', $model);
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();
        $data = $request->validated();
        $model->fill(collect($data)->only(['name', 'phone', 'is_active'])->all())->save();
        if (isset($data['role_id']) || isset($data['status'])) {
            $membership->fill(collect($data)->only(['role_id', 'status'])->all())->save();
        }
        $audit->record('user.updated', $model);

        return $this->show($user);
    }

    public function destroy(int $user)
    {
        $model = User::query()->findOrFail($user);
        $this->authorize('delete', $model);
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();
        $membership->status = 'disabled';
        $membership->save();

        return new MessageResource(['message' => 'User disabled for this store.']);
    }

    public function issuingPolicy(int $user, IssuingPolicyResolver $resolver)
    {
        $model = User::query()->findOrFail($user);
        $this->authorize('view', $model);
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();

        return new UserIssuingPolicyResource([
            'user_id' => $user,
            'overrides' => $membership->only([
                'max_discount_percent', 'max_discount_amount', 'allow_credit_sales', 'max_credit_limit',
                'require_manager_approval_above', 'can_issue_posted_directly', 'draft_only',
                'max_backdated_days', 'can_reprint_or_void_after_shift_close',
            ]),
            'resolved' => $resolver->resolve($membership),
        ]);
    }

    public function updateIssuingPolicy(UpdateIssuingPolicyRequest $request, int $user, AuditLogger $audit)
    {
        Gate::authorize('manage-policies');
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();
        $data = $request->validated();
        $before = $membership->toArray();
        $membership->fill($data)->save();
        $audit->record('issuing_policy.updated', $membership, $before, $membership->fresh()->toArray());

        return new UserIssuingPolicyResource($membership->fresh()->toArray());
    }
}
