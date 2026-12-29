<?php

namespace App\Services\Auth;

use App\Models\Cashbox;
use App\Models\Customer;
use App\Models\IssuingPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StoreProvisioner
{
    public function registerOwner(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'is_active' => true,
            ]);

            $store = $this->createStore([
                'name' => $data['store_name'],
                'code' => $data['store_code'] ?? strtoupper(Str::slug($data['store_name'], '')),
                'phone' => $data['store_phone'] ?? null,
                'address' => $data['store_address'] ?? null,
            ], $user);

            $user->current_store_id = $store->id;
            $user->save();

            return [$user, $store];
        });
    }

    public function createStore(array $data, User $owner): Store
    {
        $store = Store::query()->create([
            'name' => $data['name'],
            'code' => $data['code'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'currency' => 'EGP',
            'receipt_header' => [
                'title' => $data['name'],
                'tax_number' => $data['tax_number'] ?? null,
                'footer' => 'شكراً لتسوقكم',
            ],
            'is_active' => true,
        ]);

        foreach (PermissionCatalog::ALL as $name => $group) {
            Permission::query()->firstOrCreate(['name' => $name], ['group' => $group]);
        }

        $permissionIds = Permission::query()->pluck('id', 'name');

        foreach (PermissionCatalog::ROLE_PERMISSIONS as $slug => $names) {
            $role = Role::query()->withoutGlobalScopes()->create([
                'store_id' => $store->id,
                'name' => str_replace('_', ' ', $slug),
                'slug' => $slug,
                'is_system' => true,
            ]);

            $ids = $names === ['*']
                ? $permissionIds->values()->all()
                : collect($names)->map(fn ($name) => $permissionIds[$name])->all();
            $role->permissions()->sync($ids);

            IssuingPolicy::query()->withoutGlobalScopes()->create(array_merge(
                ['store_id' => $store->id, 'role_id' => $role->id],
                PermissionCatalog::ROLE_POLICIES[$slug],
            ));
        }

        $ownerRole = Role::query()->withoutGlobalScopes()->where('store_id', $store->id)->where('slug', 'store_owner')->firstOrFail();
        StoreUserPermission::query()->withoutGlobalScopes()->create([
            'store_id' => $store->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
        ]);

        Customer::query()->withoutGlobalScopes()->create([
            'store_id' => $store->id,
            'name' => 'عميل نقدي',
            'is_walk_in' => true,
            'is_active' => true,
        ]);

        Cashbox::query()->withoutGlobalScopes()->create([
            'store_id' => $store->id,
            'name' => 'الخزينة الرئيسية',
            'kind' => 'cash',
            'current_balance' => 0,
            'is_active' => true,
        ]);

        return $store;
    }
}
