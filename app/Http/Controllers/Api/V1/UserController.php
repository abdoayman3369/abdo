<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Services\Access\IssuingPolicyResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(CurrentStore $currentStore)
    {
        $ids = StoreUserPermission::query()->pluck('user_id');

        return User::query()->whereIn('id', $ids)->get(['id', 'name', 'email', 'phone', 'is_active']);
    }

    public function store(Request $request, CurrentStore $currentStore, AuditLogger $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'email' => ['required', 'email'],
            'phone' => ['nullable', 'string'],
            'password' => ['required', Password::min(8)],
            'role_id' => ['required', 'integer'],
        ]);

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

        return response()->json($user, 201);
    }

    public function show(int $user)
    {
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();

        return ['user' => User::query()->findOrFail($user), 'membership' => $membership->load('role')];
    }

    public function update(Request $request, int $user, AuditLogger $audit)
    {
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();
        $model = User::query()->findOrFail($user);
        $data = $request->validate([
            'name' => ['sometimes', 'string'],
            'phone' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'role_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'in:active,disabled'],
        ]);
        $model->fill(collect($data)->only(['name', 'phone', 'is_active'])->all())->save();
        if (isset($data['role_id']) || isset($data['status'])) {
            $membership->fill(collect($data)->only(['role_id', 'status'])->all())->save();
        }
        $audit->record('user.updated', $model);

        return $this->show($user);
    }

    public function destroy(int $user)
    {
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();
        $membership->status = 'disabled';
        $membership->save();

        return response()->json(['message' => 'User disabled for this store.']);
    }

    public function issuingPolicy(int $user, IssuingPolicyResolver $resolver)
    {
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();

        return [
            'user_id' => $user,
            'overrides' => $membership->only([
                'max_discount_percent', 'max_discount_amount', 'allow_credit_sales', 'max_credit_limit',
                'require_manager_approval_above', 'can_issue_posted_directly', 'draft_only',
                'max_backdated_days', 'can_reprint_or_void_after_shift_close',
            ]),
            'resolved' => $resolver->resolve($membership),
        ];
    }

    public function updateIssuingPolicy(Request $request, int $user, AuditLogger $audit)
    {
        $membership = StoreUserPermission::query()->where('user_id', $user)->firstOrFail();
        $data = $request->validate([
            'max_discount_percent' => ['nullable', 'numeric'],
            'max_discount_amount' => ['nullable', 'numeric'],
            'allow_credit_sales' => ['nullable', 'boolean'],
            'max_credit_limit' => ['nullable', 'numeric'],
            'require_manager_approval_above' => ['nullable', 'numeric'],
            'can_issue_posted_directly' => ['nullable', 'boolean'],
            'draft_only' => ['nullable', 'boolean'],
            'max_backdated_days' => ['nullable', 'integer'],
            'can_reprint_or_void_after_shift_close' => ['nullable', 'boolean'],
        ]);
        $before = $membership->toArray();
        $membership->fill($data)->save();
        $audit->record('issuing_policy.updated', $membership, $before, $membership->fresh()->toArray());

        return $membership->fresh();
    }
}
