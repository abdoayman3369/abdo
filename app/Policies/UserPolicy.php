<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\User;

class UserPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, User $model): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('users.manage'); }
    public function update(User $user, User $model): bool { return $this->allows('users.manage'); }
    public function delete(User $user, User $model): bool { return $this->allows('users.manage'); }
    public function managePolicy(User $user): bool { return $this->allows('policies.manage'); }
}
