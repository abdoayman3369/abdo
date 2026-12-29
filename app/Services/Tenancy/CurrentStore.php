<?php

namespace App\Services\Tenancy;

use App\Models\Store;
use App\Models\StoreUserPermission;

class CurrentStore
{
    private ?Store $store = null;

    private ?StoreUserPermission $membership = null;

    public function set(?Store $store, ?StoreUserPermission $membership = null): void
    {
        $this->store = $store;
        $this->membership = $membership;
    }

    public function id(): ?int
    {
        return $this->store?->id;
    }

    public function get(): ?Store
    {
        return $this->store;
    }

    public function membership(): ?StoreUserPermission
    {
        return $this->membership;
    }

    public function require(): Store
    {
        if (! $this->store) {
            abort(400, 'Store context is required.');
        }

        return $this->store;
    }
}
