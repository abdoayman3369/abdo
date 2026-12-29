<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Brand;
use App\Models\User;

class BrandPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('catalog.manage'); }
    public function update(User $user, Brand $brand): bool { return $this->allows('catalog.manage'); }
    public function delete(User $user, Brand $brand): bool { return $this->allows('catalog.manage'); }
}
