<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Services\Access\IssuingPolicyResolver;
use App\Services\Tenancy\CurrentStore;

trait ChecksStorePermission
{
    protected function member(?User $user = null): bool
    {
        return app(CurrentStore::class)->membership() !== null;
    }

    protected function allows(string $permission): bool
    {
        $membership = app(CurrentStore::class)->membership();

        return $membership !== null && app(IssuingPolicyResolver::class)->can($membership, $permission);
    }

    protected function allowsAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->allows($permission)) {
                return true;
            }
        }

        return false;
    }
}
