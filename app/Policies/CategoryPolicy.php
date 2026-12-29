<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('catalog.manage'); }
    public function update(User $user, Category $category): bool { return $this->allows('catalog.manage'); }
    public function delete(User $user, Category $category): bool { return $this->allows('catalog.manage'); }
}
