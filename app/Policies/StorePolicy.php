<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Store;
use App\Models\User;

class StorePolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return true; }
    public function view(User $user, Store $store): bool { return $this->member(); }
    public function update(User $user, Store $store): bool { return $this->allows('policies.manage') || $this->allows('users.manage'); }
    public function switch(User $user, mixed $store = null): bool { return true; }
}
