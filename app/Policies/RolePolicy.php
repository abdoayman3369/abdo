<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Role $role): bool { return $this->member(); }
    public function update(User $user, Role $role): bool { return $this->allows('policies.manage'); }
}
