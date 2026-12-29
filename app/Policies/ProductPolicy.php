<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Product $product): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('catalog.manage'); }
    public function update(User $user, Product $product): bool { return $this->allows('catalog.manage'); }
    public function delete(User $user, Product $product): bool { return $this->allows('catalog.manage'); }
}
